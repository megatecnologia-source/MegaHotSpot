<?php
/**
 * api/v1/export.php
 * Exportação de leads em CSV (UTF-8 com BOM), com CPF mascarado e dados de visitas.
 */
require_once __DIR__ . '/../../config/security.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/crypto.php';
require_once __DIR__ . '/../../config/db.php';

secure_session_start();

if (!isset($_SESSION['estabelecimento_id'])) {
    http_response_code(401);
    exit("Não autorizado.");
}

$idEstab    = (int) $_SESSION['estabelecimento_id'];
$locationId = isset($_GET['location_id']) && $_GET['location_id'] !== '' ? (int) $_GET['location_id'] : null;

try {
    $pdo = DB::getInstance();

    $where  = "l.estabelecimento_id = :id";
    $params = [':id' => $idEstab];
    if ($locationId !== null && $locationId > 0) {
        $where .= " AND l.location_id = :loc_id";
        $params[':loc_id'] = $locationId;
    }

    $stmt = $pdo->prepare("
        SELECT
            l.nome,
            l.cpf_last4,
            l.cpf,
            l.whatsapp,
            l.email,
            l.instagram,
            l.data_nascimento,
            l.genero,
            loc.nome AS location_nome,
            (SELECT COUNT(*) FROM visits v WHERE v.lead_id = l.id) AS total_visitas,
            (SELECT MAX(v.started_at) FROM visits v WHERE v.lead_id = l.id) AS ultima_visita,
            l.mac_address,
            l.data_cadastro,
            l.data_atualizacao
        FROM leads l
        LEFT JOIN locations loc ON loc.id = l.location_id
        WHERE $where
        ORDER BY l.data_cadastro DESC
    ");
    $stmt->execute($params);
    $leads = $stmt->fetchAll();

    $filename = 'leads-' . date('Y-m-d-His') . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    echo "\xEF\xBB\xBF";

    $out = fopen('php://output', 'w');

    fputcsv($out, [
        'Nome',
        'CPF',
        'WhatsApp',
        'E-mail',
        'Instagram',
        'Data Nascimento',
        'Gênero',
        'Unidade',
        'Total Visitas',
        'Última Visita',
        'Endereço MAC',
        'Data Cadastro',
        'Data Atualização',
    ], ';');

    foreach ($leads as $lead) {
        $last4 = $lead['cpf_last4'] ?: substr(normalize_cpf((string) ($lead['cpf'] ?? '')), -4);
        fputcsv($out, [
            $lead['nome'],
            mask_cpf($last4),
            $lead['whatsapp'],
            $lead['email'] ?? '',
            $lead['instagram'] ?? '',
            $lead['data_nascimento'] ?? '',
            $lead['genero'] ?? '',
            $lead['location_nome'] ?? 'Padrão',
            (int) $lead['total_visitas'],
            $lead['ultima_visita'] ?? '',
            $lead['mac_address'] ?? '',
            $lead['data_cadastro'],
            $lead['data_atualizacao'] ?? '',
        ], ';');
    }

    fclose($out);
    exit;
} catch (Throwable $e) {
    log_internal_error('export', $e);
    http_response_code(500);
    exit("Erro ao exportar dados.");
}
