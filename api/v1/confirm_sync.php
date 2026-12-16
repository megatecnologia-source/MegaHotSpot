<?php
/**
 * api/v1/confirm_sync.php
 * Recebe lista de usernames do hotspot (nome + 4 dígitos do WhatsApp) criados no MikroTik
 * e marca os leads pendentes da unidade como 'synced'.
 * Retorna confirmados/rejeitados e registra rejeições no log do servidor sem expor CPF.
 */
require_once __DIR__ . '/../../config/security.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/crypto.php';
require_once __DIR__ . '/../../config/db.php';

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

$token = trim((string) ($_SERVER['HTTP_X_AUTH_TOKEN'] ?? ''));
$input = json_decode(file_get_contents('php://input'), true);

if ($token === '') {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Token ausente."]);
    exit;
}

if (!is_array($input) || empty($input['usernames']) || !is_array($input['usernames'])) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Dados inválidos."]);
    exit;
}

$maskUsernameForLog = static function (string $value): string {
    $value = trim($value);
    if ($value === '') {
        return '(vazio)';
    }
    if (strlen($value) <= 2) {
        return '**';
    }
    return substr($value, 0, 2) . '***' . substr($value, -1);
};

try {
    $pdo = DB::getInstance();
    $ctx = resolve_token_context($pdo, $token);

    if (!$ctx) {
        http_response_code(403);
        echo json_encode(["status" => "error", "message" => "Não autorizado."]);
        exit;
    }

    $estabId    = (int) $ctx['estabelecimento_id'];
    $locationId = $ctx['location_id'] !== null ? (int) $ctx['location_id'] : null;

    if ($locationId !== null) {
        $stmtUpdate = $pdo->prepare("
            UPDATE leads
            SET mikrotik_sync_status = 'synced', mikrotik_synced_at = NOW()
            WHERE estabelecimento_id = :estab_id
              AND location_id = :loc_id
              AND hotspot_username = :username
              AND mikrotik_sync_status = 'pending'
        ");
    } else {
        $stmtUpdate = $pdo->prepare("
            UPDATE leads
            SET mikrotik_sync_status = 'synced', mikrotik_synced_at = NOW()
            WHERE estabelecimento_id = :estab_id
              AND hotspot_username = :username
              AND mikrotik_sync_status = 'pending'
        ");
    }

    $received = count($input['usernames']);
    $updated  = 0;
    $rejected = 0;
    $seen     = [];

    foreach ($input['usernames'] as $rawUsername) {
        if (!is_string($rawUsername) && !is_int($rawUsername) && !is_float($rawUsername)) {
            $rejected++;
            error_log('[MegaHotspot] confirm_sync rejeitou username de tipo inválido.');
            continue;
        }

        $username = trim((string) $rawUsername);
        if ($username === '' || strlen($username) > 100 || !preg_match('/^[A-Za-z0-9._-]+$/', $username)) {
            $rejected++;
            error_log('[MegaHotspot] confirm_sync rejeitou username inválido (' . $maskUsernameForLog($username) . ').');
            continue;
        }

        $dedupeKey = strtolower($username);
        if (isset($seen[$dedupeKey])) {
            continue;
        }
        $seen[$dedupeKey] = true;

        $params = [
            ':estab_id' => $estabId,
            ':username' => $username,
        ];
        if ($locationId !== null) {
            $params[':loc_id'] = $locationId;
        }

        $stmtUpdate->execute($params);
        if ($stmtUpdate->rowCount() > 0) {
            $updated++;
        } else {
            $rejected++;
            error_log('[MegaHotspot] confirm_sync rejeitou username sem lead pendente na unidade (' . $maskUsernameForLog($username) . ').');
        }
    }

    echo json_encode([
        "status"   => "success",
        "updated"  => $updated,
        "rejected" => $rejected,
        "received" => $received,
    ]);
} catch (Throwable $e) {
    log_internal_error('confirm_sync', $e);
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Erro interno."]);
}
