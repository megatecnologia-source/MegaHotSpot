<?php
/**
 * api/v1/confirm_sync.php
 * Recebe lista de usernames (CPFs somente números) criados no MikroTik e marca como 'synced' via cpf_hash.
 */
require_once __DIR__ . '/../../config/security.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/crypto.php';
require_once __DIR__ . '/../../config/db.php';

header('Content-Type: application/json');

$token = trim((string) ($_SERVER['HTTP_X_AUTH_TOKEN'] ?? ''));
$input = json_decode(file_get_contents('php://input'), true);

if ($token === '' || !is_array($input) || empty($input['usernames']) || !is_array($input['usernames'])) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Dados inválidos."]);
    exit;
}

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

    $hashes = [];
    foreach ($input['usernames'] as $username) {
        $digits = normalize_cpf((string) $username);
        if ($digits !== '') {
            $hashes[] = hash('sha256', $digits);
        }
    }

    if (empty($hashes)) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Nenhum username válido."]);
        exit;
    }

    $placeholders = implode(',', array_fill(0, count($hashes), '?'));
    if ($locationId !== null) {
        $sql = "UPDATE leads
                SET mikrotik_sync_status = 'synced', mikrotik_synced_at = NOW()
                WHERE estabelecimento_id = ? AND location_id = ? AND cpf_hash IN ($placeholders)";
        $params = array_merge([$estabId, $locationId], $hashes);
    } else {
        $sql = "UPDATE leads
                SET mikrotik_sync_status = 'synced', mikrotik_synced_at = NOW()
                WHERE estabelecimento_id = ? AND cpf_hash IN ($placeholders)";
        $params = array_merge([$estabId], $hashes);
    }

    $stmtUpdate = $pdo->prepare($sql);
    $stmtUpdate->execute($params);

    echo json_encode(["status" => "success", "updated" => $stmtUpdate->rowCount()]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Erro interno."]);
}
