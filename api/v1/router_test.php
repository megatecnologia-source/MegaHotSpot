<?php
/**
 * api/v1/router_test.php
 * Testa a conexão REST API com o MikroTik de uma location ou estabelecimento.
 */
require_once __DIR__ . '/../../config/security.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/crypto.php';
require_once __DIR__ . '/../../config/db.php';

secure_session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['superadmin_id'])) {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Não autorizado."]);
    exit;
}

validate_csrf_token();

$input      = json_decode(file_get_contents('php://input'), true);
$locationId = (int) ($input['location_id'] ?? 0);
$id         = (int) ($input['id'] ?? 0);

if ($locationId <= 0 && $id <= 0) {
    echo json_encode(["status" => "error", "message" => "ID inválido."]);
    exit;
}

try {
    $pdo = DB::getInstance();

    if ($locationId > 0) {
        $stmt = $pdo->prepare("
            SELECT mikrotik_ip, mikrotik_port, mikrotik_api_user, mikrotik_api_pass_encrypted, '' AS mikrotik_api_pass
            FROM locations
            WHERE id = ?
        ");
        $stmt->execute([$locationId]);
    } else {
        $stmt = $pdo->prepare("
            SELECT mikrotik_ip, mikrotik_port, mikrotik_api_user, mikrotik_api_pass_encrypted, mikrotik_api_pass
            FROM estabelecimentos
            WHERE id = ?
        ");
        $stmt->execute([$id]);
    }

    $target = $stmt->fetch();
    if (!$target || empty($target['mikrotik_ip'])) {
        echo json_encode(["status" => "error", "message" => "Dados MikroTik não configurados para este alvo."]);
        exit;
    }

    $mkPass = resolve_mikrotik_password($target);

    $ch = curl_init("https://{$target['mikrotik_ip']}:{$target['mikrotik_port']}/rest/ip/hotspot/user?.limit=1");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD        => "{$target['mikrotik_api_user']}:{$mkPass}",
        CURLOPT_HTTPAUTH       => CURLAUTH_BASIC,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_TIMEOUT        => 5,
    ]);

    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code === 200) {
        echo json_encode(["status" => "success", "message" => "Conexão estabelecida com sucesso!"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Falha na conexão. HTTP Code: $code. Verifique IP, Porta e Credenciais."]);
    }
} catch (Throwable $e) {
    echo json_encode(["status" => "error", "message" => "Erro interno ao testar conexão."]);
}
