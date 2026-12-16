<?php
/**
 * api/v1/mac_check.php
 * Verifica se o MAC ou cpf_hash pertence a um lead do estabelecimento/location
 * e se exige revalidação (> 6 meses). Nunca expõe CPF completo nem senha.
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

    $macRaw  = strtoupper(trim((string) ($input['mac'] ?? '')));
    $mac     = ($macRaw !== '' && $macRaw !== '$(MAC)') ? substr($macRaw, 0, 17) : '';
    $cpfHash = strtolower(trim((string) ($input['cpf_hash'] ?? '')));
    if ($cpfHash === '' && !empty($input['cpf'])) {
        $cpfHash = hash_cpf((string) $input['cpf']);
    }

    $lead = null;
    if (preg_match('/^[a-f0-9]{64}$/', $cpfHash)) {
        $stmt = $pdo->prepare("
            SELECT id, estabelecimento_id, location_id, hotspot_username, nome, whatsapp,
                   cpf_encrypted, cpf_hash, data_cadastro, data_atualizacao, mikrotik_sync_status
            FROM leads
            WHERE estabelecimento_id = :estab_id AND cpf_hash = :cpf_hash
            LIMIT 1
        ");
        $stmt->execute([':estab_id' => $estabId, ':cpf_hash' => $cpfHash]);
        $lead = $stmt->fetch();
    } elseif ($mac !== '') {
        if ($locationId !== null) {
            $stmt = $pdo->prepare("
                SELECT id, estabelecimento_id, location_id, hotspot_username, nome, whatsapp,
                       cpf_encrypted, cpf_hash, data_cadastro, data_atualizacao, mikrotik_sync_status
                FROM leads
                WHERE estabelecimento_id = :estab_id
                  AND (location_id = :loc_id OR location_id IS NULL)
                  AND mac_address = :mac
                ORDER BY COALESCE(data_atualizacao, data_cadastro) DESC
                LIMIT 1
            ");
            $stmt->execute([':estab_id' => $estabId, ':loc_id' => $locationId, ':mac' => $mac]);
        } else {
            $stmt = $pdo->prepare("
                SELECT id, estabelecimento_id, location_id, hotspot_username, nome, whatsapp,
                       cpf_encrypted, cpf_hash, data_cadastro, data_atualizacao, mikrotik_sync_status
                FROM leads
                WHERE estabelecimento_id = :estab_id AND mac_address = :mac
                ORDER BY COALESCE(data_atualizacao, data_cadastro) DESC
                LIMIT 1
            ");
            $stmt->execute([':estab_id' => $estabId, ':mac' => $mac]);
        }
        $lead = $stmt->fetch();
    }

    if (!$lead) {
        echo json_encode([
            "status"             => "success",
            "known"              => false,
            "eligible"           => false,
            "needs_revalidation" => false,
        ]);
        exit;
    }

    $needsRevalidation = lead_needs_revalidation($lead['data_atualizacao'], $lead['data_cadastro']);
    $loginUsername     = resolve_lead_login_username($pdo, $lead);
    $redirectUrl       = parse_redirect_url($ctx['redirect_url'] ?? null);
    if ($redirectUrl === false) {
        $redirectUrl = null;
    }

    echo json_encode([
        "status"               => "success",
        "known"                => true,
        "eligible"             => !$needsRevalidation,
        "needs_revalidation"   => $needsRevalidation,
        "lead_id"              => (int) $lead['id'],
        "cpf_hash"             => $lead['cpf_hash'],
        "mikrotik_sync_status" => $lead['mikrotik_sync_status'],
        "username"             => $loginUsername,
        "redirect_url"         => $redirectUrl,
    ]);
} catch (Throwable $e) {
    log_internal_error('mac_check', $e);
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Erro interno no servidor."]);
}
