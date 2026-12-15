<?php
/**
 * api/v1/pending_users.php
 * Retorna usuários pendentes para sincronização Pull pelo MikroTik.
 * Username = primeiro nome normalizado + 4 últimos dígitos do WhatsApp (único por unidade).
 * Descriptografa password (senha_hotspot) apenas na resposta.
 */
require_once __DIR__ . '/../../config/security.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/crypto.php';
require_once __DIR__ . '/../../config/db.php';

header('Content-Type: application/json');

$token = trim((string) ($_SERVER['HTTP_X_AUTH_TOKEN'] ?? ''));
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

    if ($locationId !== null) {
        $stmtLeads = $pdo->prepare("
            SELECT id, estabelecimento_id, location_id, hotspot_username, nome, whatsapp,
                   senha_hotspot, senha_hotspot_encrypted
            FROM leads
            WHERE estabelecimento_id = ? AND location_id = ? AND mikrotik_sync_status = 'pending'
            ORDER BY id ASC
            LIMIT 20
        ");
        $stmtLeads->execute([$estabId, $locationId]);
    } else {
        $stmtLeads = $pdo->prepare("
            SELECT id, estabelecimento_id, location_id, hotspot_username, nome, whatsapp,
                   senha_hotspot, senha_hotspot_encrypted
            FROM leads
            WHERE estabelecimento_id = ? AND mikrotik_sync_status = 'pending'
            ORDER BY id ASC
            LIMIT 20
        ");
        $stmtLeads->execute([$estabId]);
    }

    $leads    = $stmtLeads->fetchAll();
    $usuarios = [];

    foreach ($leads as $l) {
        $passDecrypted = !empty($l['senha_hotspot_encrypted'])
            ? decrypt_value($l['senha_hotspot_encrypted'])
            : (string) ($l['senha_hotspot'] ?? '');

        if (empty($passDecrypted)) {
            continue;
        }

        $username = ensure_lead_hotspot_username($pdo, $l);
        if ($username === '') {
            continue;
        }

        $usuarios[] = [
            "username" => (string) $username,
            "password" => (string) $passDecrypted,
            "profile"  => $ctx['mikrotik_profile'],
        ];
    }

    echo json_encode([
        "status"   => "success",
        "total"    => count($usuarios),
        "usuarios" => $usuarios,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Erro interno."]);
}
