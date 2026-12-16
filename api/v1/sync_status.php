<?php
/**
 * api/v1/sync_status.php
 * Retorna o status de sincronização MikroTik de um lead via cpf_hash (polling do portal).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/db.php';

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');
apply_portal_cors_headers('GET, OPTIONS', 'Content-Type, X-Auth-Token');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method Not Allowed."]);
    exit;
}

$token = trim((string) ($_SERVER['HTTP_X_AUTH_TOKEN'] ?? ''));
if ($token === '') {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Token ausente."]);
    exit;
}

$cpfHash = strtolower(trim((string) ($_GET['cpf_hash'] ?? '')));
if (!preg_match('/^[a-f0-9]{64}$/', $cpfHash)) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Parâmetro cpf_hash inválido."]);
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

    $stmt = $pdo->prepare("
        SELECT mikrotik_sync_status, mikrotik_synced_at, hotspot_username
        FROM leads
        WHERE estabelecimento_id = :estab_id AND cpf_hash = :cpf_hash
        LIMIT 1
    ");
    $stmt->execute([
        ':estab_id' => (int) $ctx['estabelecimento_id'],
        ':cpf_hash' => $cpfHash,
    ]);
    $lead = $stmt->fetch();

    if (!$lead) {
        http_response_code(404);
        echo json_encode(["status" => "error", "message" => "Lead não encontrado."]);
        exit;
    }

    $redirectUrl = parse_redirect_url($ctx['redirect_url'] ?? null);
    if ($redirectUrl === false) {
        $redirectUrl = null;
    }

    echo json_encode([
        "status"             => $lead['mikrotik_sync_status'],
        "mikrotik_synced_at" => $lead['mikrotik_synced_at'],
        "username"           => $lead['hotspot_username'] !== null ? (string) $lead['hotspot_username'] : null,
        "redirect_url"       => $redirectUrl,
    ]);
} catch (Throwable $e) {
    log_internal_error('sync_status', $e);
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Erro interno no servidor."]);
}
