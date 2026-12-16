<?php
/**
 * api/v1/visit.php
 * Registra visitas de retorno / recadastro / conexão confirmada para um lead.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/crypto.php';
require_once __DIR__ . '/../../config/db.php';

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');
apply_portal_cors_headers('POST, OPTIONS', 'Content-Type, X-Auth-Token');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method Not Allowed."]);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Invalid JSON payload."]);
    exit;
}

$token = trim((string) ($_SERVER['HTTP_X_AUTH_TOKEN'] ?? $input['token'] ?? ''));
if ($token === '') {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Token ausente."]);
    exit;
}

try {
    $pdo = DB::getInstance();
    $ctx = resolve_token_context($pdo, $token);

    if (!$ctx) {
        http_response_code(403);
        echo json_encode(["status" => "error", "message" => "Token inválido ou inativo."]);
        exit;
    }

    $estabId    = (int) $ctx['estabelecimento_id'];
    $locationId = $ctx['location_id'] !== null ? (int) $ctx['location_id'] : null;

    $leadId          = (int) ($input['lead_id'] ?? 0);
    $hotspotUsername = trim((string) ($input['username'] ?? ''));
    $cpfHash         = strtolower(trim((string) ($input['cpf_hash'] ?? '')));
    if ($cpfHash === '' && !empty($input['cpf'])) {
        $cpfHash = hash_cpf((string) $input['cpf']);
    }

    $source = trim((string) ($input['source'] ?? 'return'));
    if (!in_array($source, ['first', 'return', 'recadastro'], true)) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Parâmetro source inválido."]);
        exit;
    }

    $lead = false;
    if ($leadId > 0) {
        $stmtLead = $pdo->prepare("
            SELECT id, data_cadastro, data_atualizacao
            FROM leads
            WHERE id = :id AND estabelecimento_id = :estab_id
            LIMIT 1
        ");
        $stmtLead->execute([':id' => $leadId, ':estab_id' => $estabId]);
        $lead = $stmtLead->fetch();
    } elseif ($hotspotUsername !== '') {
        if ($locationId !== null) {
            $stmtLead = $pdo->prepare("
                SELECT id, data_cadastro, data_atualizacao
                FROM leads
                WHERE estabelecimento_id = :estab_id
                  AND (location_id = :loc_id OR location_id IS NULL)
                  AND hotspot_username = :username
                LIMIT 1
            ");
            $stmtLead->execute([':estab_id' => $estabId, ':loc_id' => $locationId, ':username' => $hotspotUsername]);
        } else {
            $stmtLead = $pdo->prepare("
                SELECT id, data_cadastro, data_atualizacao
                FROM leads
                WHERE estabelecimento_id = :estab_id AND hotspot_username = :username
                LIMIT 1
            ");
            $stmtLead->execute([':estab_id' => $estabId, ':username' => $hotspotUsername]);
        }
        $lead = $stmtLead->fetch();

        // Compatibilidade com leads legados já sincronizados com username = CPF (11 dígitos)
        if (!$lead && preg_match('/^\d{11}$/', $hotspotUsername)) {
            $stmtLegacy = $pdo->prepare("
                SELECT id, data_cadastro, data_atualizacao
                FROM leads
                WHERE estabelecimento_id = :estab_id AND cpf_hash = :cpf_hash
                LIMIT 1
            ");
            $stmtLegacy->execute([':estab_id' => $estabId, ':cpf_hash' => hash_cpf($hotspotUsername)]);
            $lead = $stmtLegacy->fetch();
        }
    } elseif (preg_match('/^[a-f0-9]{64}$/', $cpfHash)) {
        $stmtLead = $pdo->prepare("
            SELECT id, data_cadastro, data_atualizacao
            FROM leads
            WHERE estabelecimento_id = :estab_id AND cpf_hash = :cpf_hash
            LIMIT 1
        ");
        $stmtLead->execute([':estab_id' => $estabId, ':cpf_hash' => $cpfHash]);
        $lead = $stmtLead->fetch();
    } else {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Informe lead_id, username ou cpf_hash."]);
        exit;
    }

    if (!$lead) {
        http_response_code(404);
        echo json_encode(["status" => "error", "message" => "Lead não encontrado."]);
        exit;
    }

    $resolvedLeadId    = (int) $lead['id'];
    $needsRevalidation = lead_needs_revalidation($lead['data_atualizacao'], $lead['data_cadastro']);

    $macRaw = strtoupper(trim((string) ($input['mac'] ?? '')));
    $macDb  = ($macRaw !== '' && $macRaw !== '$(MAC)') ? substr($macRaw, 0, 17) : null;
    $ipRaw  = trim((string) ($input['ip'] ?? get_client_ip()));
    $ipDb   = ($ipRaw !== '' && $ipRaw !== '$(IP)') ? substr($ipRaw, 0, 45) : null;
    $dur    = isset($input['duration_seconds']) ? (int) $input['duration_seconds'] : null;
    $bytes  = isset($input['bytes']) ? (int) $input['bytes'] : null;

    // Evita duplicação acidental na mesma janela de 60s (ex.: login.html + alogin.html no mesmo acesso)
    $stmtDup = $pdo->prepare("
        SELECT id FROM visits
        WHERE lead_id = :lead_id
          AND estabelecimento_id = :estab_id
          AND started_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmtDup->execute([':lead_id' => $resolvedLeadId, ':estab_id' => $estabId]);
    $recent = $stmtDup->fetch();

    if ($recent) {
        echo json_encode([
            "status"             => "success",
            "visit_id"           => (int) $recent['id'],
            "deduplicated"       => true,
            "needs_revalidation" => $needsRevalidation,
        ]);
        exit;
    }

    $stmtInsert = $pdo->prepare("
        INSERT INTO visits (lead_id, estabelecimento_id, location_id, mac_address, ip_address, duration_seconds, bytes, source)
        VALUES (:lead_id, :estab_id, :loc_id, :mac, :ip, :dur, :bytes, :source)
    ");
    $stmtInsert->execute([
        ':lead_id'  => $resolvedLeadId,
        ':estab_id' => $estabId,
        ':loc_id'   => $locationId,
        ':mac'      => $macDb,
        ':ip'       => $ipDb,
        ':dur'      => $dur,
        ':bytes'    => $bytes,
        ':source'   => $source,
    ]);

    if ($macDb !== null) {
        $stmtMac = $pdo->prepare("UPDATE leads SET mac_address = :mac WHERE id = :id");
        $stmtMac->execute([':mac' => $macDb, ':id' => $resolvedLeadId]);
    }

    http_response_code(201);
    echo json_encode([
        "status"             => "success",
        "visit_id"           => (int) $pdo->lastInsertId(),
        "deduplicated"       => false,
        "needs_revalidation" => $needsRevalidation,
    ]);
} catch (Throwable $e) {
    log_internal_error('visit', $e);
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Erro interno no servidor."]);
}
