<?php
/**
 * api/v1/leads.php
 * Listagem paginada de leads com CPF mascarado, métricas de visitas e filtro por unidade.
 */
require_once __DIR__ . '/../../config/security.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/crypto.php';
require_once __DIR__ . '/../../config/db.php';

secure_session_start();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method Not Allowed."]);
    exit;
}

if (!isset($_SESSION['estabelecimento_id'])) {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Não autenticado."]);
    exit;
}

$estabelecimentoId = (int) $_SESSION['estabelecimento_id'];
$page       = max(1, (int) ($_GET['page'] ?? 1));
$perPage    = min(100, max(1, (int) ($_GET['per_page'] ?? 50)));
$busca      = trim((string) ($_GET['busca'] ?? ''));
$locationId = isset($_GET['location_id']) && $_GET['location_id'] !== '' ? (int) $_GET['location_id'] : null;
$offset     = ($page - 1) * $perPage;

try {
    $pdo = DB::getInstance();

    // Lista de unidades do estabelecimento
    $stmtLocs = $pdo->prepare("
        SELECT id, nome, tipo, ativo
        FROM locations
        WHERE estabelecimento_id = :id
        ORDER BY id ASC
    ");
    $stmtLocs->execute([':id' => $estabelecimentoId]);
    $locations = $stmtLocs->fetchAll();

    // Cláusula WHERE para leads
    $whereParts = ["l.estabelecimento_id = :id"];
    $params     = [':id' => $estabelecimentoId];

    if ($locationId !== null && $locationId > 0) {
        $whereParts[]      = "l.location_id = :loc_id";
        $params[':loc_id'] = $locationId;
    }

    if ($busca !== '') {
        $buscaDigits = normalize_cpf($busca);
        if (strlen($buscaDigits) === 11) {
            $whereParts[]        = "(l.nome LIKE :busca OR l.whatsapp LIKE :busca OR l.instagram LIKE :busca OR l.cpf_last4 LIKE :busca OR l.cpf_hash = :cpf_hash)";
            $params[':cpf_hash'] = hash('sha256', $buscaDigits);
        } else {
            $whereParts[] = "(l.nome LIKE :busca OR l.whatsapp LIKE :busca OR l.instagram LIKE :busca OR l.cpf_last4 LIKE :busca)";
        }
        $params[':busca'] = "%{$busca}%";
    }

    $whereClause = 'WHERE ' . implode(' AND ', $whereParts);

    // Total de leads filtrados
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM leads l $whereClause");
    foreach ($params as $key => $val) {
        $countStmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $countStmt->execute();
    $total = (int) $countStmt->fetchColumn();

    // Leads paginados + métricas de visita por lead
    $stmt = $pdo->prepare("
        SELECT
            l.id,
            l.cpf_last4,
            l.cpf,
            l.nome,
            l.whatsapp,
            l.email,
            l.instagram,
            l.data_nascimento,
            l.genero,
            l.location_id,
            loc.nome AS location_nome,
            l.mac_address,
            l.data_cadastro,
            l.data_atualizacao,
            l.mikrotik_sync_status,
            (SELECT COUNT(*) FROM visits v WHERE v.lead_id = l.id) AS total_visitas,
            (SELECT MAX(v.started_at) FROM visits v WHERE v.lead_id = l.id) AS ultima_visita,
            (SELECT COUNT(*) FROM visits v WHERE v.lead_id = l.id AND v.started_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS visitas_30d,
            (SELECT COUNT(*) FROM visits v WHERE v.lead_id = l.id AND v.started_at >= DATE_SUB(NOW(), INTERVAL 60 DAY)) AS visitas_60d
        FROM leads l
        LEFT JOIN locations loc ON loc.id = l.location_id
        $whereClause
        ORDER BY COALESCE(ultima_visita, l.data_cadastro) DESC
        LIMIT :limit OFFSET :offset
    ");

    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    $leads = [];
    foreach ($rows as $r) {
        $last4 = $r['cpf_last4'] ?: substr(normalize_cpf((string) ($r['cpf'] ?? '')), -4);
        $leads[] = [
            'id'                   => (int) $r['id'],
            'cpf'                  => mask_cpf($last4),
            'nome'                 => $r['nome'],
            'whatsapp'             => $r['whatsapp'],
            'email'                => $r['email'],
            'instagram'            => $r['instagram'],
            'data_nascimento'      => $r['data_nascimento'],
            'genero'               => $r['genero'],
            'location_id'          => $r['location_id'] !== null ? (int) $r['location_id'] : null,
            'location_nome'        => $r['location_nome'] ?? 'Padrão',
            'mac_address'          => $r['mac_address'],
            'data_cadastro'        => $r['data_cadastro'],
            'data_atualizacao'     => $r['data_atualizacao'],
            'mikrotik_sync_status' => $r['mikrotik_sync_status'],
            'total_visitas'        => (int) $r['total_visitas'],
            'ultima_visita'        => $r['ultima_visita'],
            'visitas_30d'          => (int) $r['visitas_30d'],
            'visitas_60d'          => (int) $r['visitas_60d'],
            'needs_revalidation'   => lead_needs_revalidation($r['data_atualizacao'], $r['data_cadastro']),
        ];
    }

    // Métricas de visitas do estabelecimento (ou unidade selecionada)
    $visitWhere  = "estabelecimento_id = :id";
    $visitParams = [':id' => $estabelecimentoId];
    if ($locationId !== null && $locationId > 0) {
        $visitWhere .= " AND location_id = :loc_id";
        $visitParams[':loc_id'] = $locationId;
    }

    $stmtVisHoje = $pdo->prepare("SELECT COUNT(*) FROM visits WHERE $visitWhere AND DATE(started_at) = CURDATE()");
    $stmtVisHoje->execute($visitParams);
    $visitasHoje = (int) $stmtVisHoje->fetchColumn();

    $stmtNovosHoje = $pdo->prepare("SELECT COUNT(*) FROM visits WHERE $visitWhere AND DATE(started_at) = CURDATE() AND source = 'first'");
    $stmtNovosHoje->execute($visitParams);
    $novosHoje = (int) $stmtNovosHoje->fetchColumn();

    $stmtRecHoje = $pdo->prepare("SELECT COUNT(*) FROM visits WHERE $visitWhere AND DATE(started_at) = CURDATE() AND source IN ('return', 'recadastro')");
    $stmtRecHoje->execute($visitParams);
    $recorrentesHoje = (int) $stmtRecHoje->fetchColumn();

    $stmtPend = $pdo->prepare("SELECT COUNT(*) FROM leads WHERE $visitWhere AND mikrotik_sync_status = 'pending'");
    $stmtPend->execute($visitParams);
    $pendentes = (int) $stmtPend->fetchColumn();

    echo json_encode([
        "total"      => $total,
        "pagina"     => $page,
        "por_pagina" => $perPage,
        "locations"  => $locations,
        "metricas"   => [
            "visitas_hoje"     => $visitasHoje,
            "novos_hoje"       => $novosHoje,
            "recorrentes_hoje" => $recorrentesHoje,
            "pendentes"        => $pendentes,
        ],
        "leads"      => $leads,
    ]);
} catch (Throwable $e) {
    log_internal_error('leads', $e);
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Erro interno no servidor."]);
}
