<?php
/**
 * api/v1/location_update.php
 * Atualiza uma unidade (location) existente.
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

$input = !empty($_POST) ? $_POST : (json_decode(file_get_contents('php://input'), true) ?: []);
$id    = (int) ($input['id'] ?? 0);
$nome  = trim((string) ($input['nome'] ?? ''));

if ($id <= 0 || $nome === '') {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "ID e nome da unidade são obrigatórios."]);
    exit;
}

try {
    $pdo = DB::getInstance();

    $stmtExist = $pdo->prepare("SELECT estabelecimento_id FROM locations WHERE id = ?");
    $stmtExist->execute([$id]);
    $loc = $stmtExist->fetch();
    if (!$loc) {
        http_response_code(404);
        echo json_encode(["status" => "error", "message" => "Unidade não encontrada."]);
        exit;
    }

    $sql = "UPDATE locations SET
                nome = :nome,
                tipo = :tipo,
                endereco = :endereco,
                mikrotik_ip = :ip,
                mikrotik_port = :port,
                mikrotik_api_user = :api_user,
                mikrotik_profile = :profile";

    $endereco = trim((string) ($input['endereco'] ?? ''));
    $params   = [
        ':id'       => $id,
        ':nome'     => $nome,
        ':tipo'     => validar_location_tipo($input['tipo'] ?? 'restaurante'),
        ':endereco' => $endereco !== '' ? $endereco : null,
        ':ip'       => trim((string) ($input['mikrotik_ip'] ?? '')),
        ':port'     => (int) ($input['mikrotik_port'] ?? 443),
        ':api_user' => trim((string) ($input['mikrotik_api_user'] ?? '')),
        ':profile'  => trim((string) ($input['mikrotik_profile'] ?? 'hotspot-guest')) ?: 'hotspot-guest',
    ];

    if (array_key_exists('redirect_url', $input)) {
        $redirectUrl = parse_redirect_url((string) $input['redirect_url']);
        if ($redirectUrl === false) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "URL de redirecionamento inválida. Use apenas http:// ou https://."]);
            exit;
        }
        $sql .= ", redirect_url = :redirect_url";
        $params[':redirect_url'] = $redirectUrl;
    }

    $mkPassPlain = (string) ($input['mikrotik_api_pass'] ?? '');
    if ($mkPassPlain !== '') {
        $sql .= ", mikrotik_api_pass_encrypted = :api_pass_enc";
        $params[':api_pass_enc'] = encrypt_value($mkPassPlain);
    }

    $sql .= " WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    write_audit_log($pdo, (int) $loc['estabelecimento_id'], 'superadmin', (int) $_SESSION['superadmin_id'], 'location_update', [
        'location_id' => $id,
    ]);

    echo json_encode(["status" => "success"]);
} catch (Throwable $e) {
    log_internal_error('location_update', $e);
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Erro ao atualizar unidade."]);
}
