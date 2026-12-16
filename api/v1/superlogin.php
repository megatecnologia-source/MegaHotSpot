<?php
/**
 * api/v1/superlogin.php
 * Endpoint de autenticação para o superadmin.
 */
require_once __DIR__ . '/../../config/security.php';
require_once __DIR__ . '/../../config/app.php';
secure_session_start();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method Not Allowed."]);
    exit;
}

require_once __DIR__ . '/../../config/db.php';

$data  = json_decode(file_get_contents('php://input'), true);
$email = $data['email'] ?? $_POST['email'] ?? '';
$pass  = $data['password'] ?? $_POST['password'] ?? '';

if (empty($email) || empty($pass)) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Preencha todos os campos."]);
    exit;
}

try {
    $pdo  = DB::getInstance();
    $stmt = $pdo->prepare("SELECT id, password_hash, must_change_password FROM superadmins WHERE email = :email LIMIT 1");
    $stmt->execute([':email' => $email]);
    $row  = $stmt->fetch();

    if ($row && password_verify($pass, $row['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['superadmin_id'] = (int) $row['id'];
        $_SESSION['superadmin_must_change_password'] = !empty($row['must_change_password']);
        echo json_encode([
            "status" => "success",
            "must_change_password" => (bool) $_SESSION['superadmin_must_change_password'],
        ]);
    } else {
        http_response_code(401);
        echo json_encode(["status" => "error", "message" => "Credenciais inválidas."]);
    }
} catch (Throwable $e) {
    log_internal_error('superlogin', $e);
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Erro interno no servidor."]);
}
