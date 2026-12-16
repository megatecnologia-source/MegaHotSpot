<?php
/**
 * api/v1/location_create.php
 * Cria uma nova unidade (location) com token próprio para um estabelecimento.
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

$estabId = (int) ($input['estabelecimento_id'] ?? 0);
$nome    = trim((string) ($input['nome'] ?? ''));

if ($estabId <= 0 || $nome === '') {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Estabelecimento e nome da unidade são obrigatórios."]);
    exit;
}

try {
    $pdo = DB::getInstance();

    $stmtCheck = $pdo->prepare("SELECT id FROM estabelecimentos WHERE id = ?");
    $stmtCheck->execute([$estabId]);
    if (!$stmtCheck->fetch()) {
        http_response_code(404);
        echo json_encode(["status" => "error", "message" => "Estabelecimento não encontrado."]);
        exit;
    }

    $token       = uuid4();
    $tipo        = validar_location_tipo($input['tipo'] ?? 'restaurante');
    $endereco    = trim((string) ($input['endereco'] ?? ''));
    $mkIp        = trim((string) ($input['mikrotik_ip'] ?? ''));
    $mkPort      = (int) ($input['mikrotik_port'] ?? 443);
    $mkUser      = trim((string) ($input['mikrotik_api_user'] ?? ''));
    $mkPassPlain = (string) ($input['mikrotik_api_pass'] ?? '');
    $mkPassEnc   = $mkPassPlain !== '' ? encrypt_value($mkPassPlain) : null;
    $mkProfile   = trim((string) ($input['mikrotik_profile'] ?? 'hotspot-guest')) ?: 'hotspot-guest';
    $redirectUrl = parse_redirect_url(isset($input['redirect_url']) ? (string) $input['redirect_url'] : '');
    if ($redirectUrl === false) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "URL de redirecionamento inválida. Use apenas http:// ou https://."]);
        exit;
    }

    $stmt = $pdo->prepare("
        INSERT INTO locations (
            estabelecimento_id, cliente_token, nome, tipo, endereco,
            mikrotik_ip, mikrotik_port, mikrotik_api_user, mikrotik_api_pass_encrypted, mikrotik_profile,
            redirect_url
        ) VALUES (
            :estab_id, :token, :nome, :tipo, :endereco,
            :ip, :port, :api_user, :api_pass_enc, :profile,
            :redirect_url
        )
    ");
    $stmt->execute([
        ':estab_id'     => $estabId,
        ':token'        => $token,
        ':nome'         => $nome,
        ':tipo'         => $tipo,
        ':endereco'     => $endereco !== '' ? $endereco : null,
        ':ip'           => $mkIp,
        ':port'         => $mkPort,
        ':api_user'     => $mkUser,
        ':api_pass_enc' => $mkPassEnc,
        ':profile'      => $mkProfile,
        ':redirect_url' => $redirectUrl,
    ]);

    $locationId = (int) $pdo->lastInsertId();
    write_audit_log($pdo, $estabId, 'superadmin', (int) $_SESSION['superadmin_id'], 'location_create', [
        'location_id' => $locationId,
    ]);

    echo json_encode(["status" => "success", "id" => $locationId, "token" => $token]);
} catch (Throwable $e) {
    log_internal_error('location_create', $e);
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Erro ao criar unidade."]);
}
