<?php
/**
 * api/v1/superadmin_password.php
 * Troca de senha do superadmin autenticado (Sprint 10 — primeiro login).
 *
 * POST (JSON ou form):
 *   current_password, new_password, new_password_confirm
 * Header: X-CSRF-TOKEN
 *
 * Regras:
 * - Exige sessão de superadmin e CSRF válido.
 * - Confere a senha atual antes de trocar.
 * - Limpa a marca must_change_password e registra em audit_logs.
 */
require_once __DIR__ . '/../../config/security.php';
require_once __DIR__ . '/../../config/app.php';
secure_session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method Not Allowed."]);
    exit;
}

if (!isset($_SESSION['superadmin_id'])) {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Sessão expirada. Faça login novamente."]);
    exit;
}

validate_csrf_token();

require_once __DIR__ . '/../../config/db.php';

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    $data = $_POST;
}

$current = (string) ($data['current_password'] ?? '');
$new     = (string) ($data['new_password'] ?? '');
$confirm = (string) ($data['new_password_confirm'] ?? '');

if ($current === '' || $new === '' || $confirm === '') {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Preencha todos os campos."]);
    exit;
}

if (strlen($new) < 8) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "A nova senha deve ter no mínimo 8 caracteres."]);
    exit;
}

if ($new !== $confirm) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "A confirmação não confere com a nova senha."]);
    exit;
}

if (hash_equals($current, $new)) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "A nova senha deve ser diferente da atual."]);
    exit;
}

try {
    $pdo  = DB::getInstance();
    $id   = (int) $_SESSION['superadmin_id'];

    $stmt = $pdo->prepare("SELECT password_hash FROM superadmins WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($current, $row['password_hash'])) {
        http_response_code(401);
        echo json_encode(["status" => "error", "message" => "Senha atual incorreta."]);
        exit;
    }

    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        "UPDATE superadmins SET password_hash = ?, must_change_password = 0 WHERE id = ?"
    );
    $stmt->execute([password_hash($new, PASSWORD_DEFAULT), $id]);

    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    if (is_string($ip) && strlen($ip) > 45) {
        $ip = substr($ip, 0, 45);
    }

    $stmt = $pdo->prepare("
        INSERT INTO audit_logs (estabelecimento_id, ator_tipo, ator_id, acao, detalhes, ip_address)
        VALUES (NULL, 'superadmin', ?, 'superadmin_password_change', ?, ?)
    ");
    $stmt->execute([$id, 'Senha alterada pelo próprio superadmin.', $ip]);

    $pdo->commit();

    $_SESSION['superadmin_must_change_password'] = false;

    echo json_encode(["status" => "success", "message" => "Senha alterada com sucesso."]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    log_internal_error('superadmin_password', $e);
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Erro interno no servidor."]);
}
