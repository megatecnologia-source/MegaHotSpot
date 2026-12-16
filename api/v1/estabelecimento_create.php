<?php
/**
 * api/v1/estabelecimento_create.php
 * Criação de estabelecimentos com criptografia da senha MikroTik e criação automática da location inicial.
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

$input = $_POST;

$upload = handle_logo_upload($input, $_FILES);
if (!$upload['ok']) {
    http_response_code($upload['status']);
    echo json_encode(["status" => "error", "message" => $upload['message']]);
    exit;
}
$logoUrl = $upload['logo_url'];

if (empty($input['nome']) || empty($input['email_login']) || empty($input['password'])) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Nome, e-mail e senha são obrigatórios."]);
    exit;
}

if ($input['password'] !== ($input['password_confirm'] ?? '')) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "As senhas não conferem."]);
    exit;
}

try {
    $pdo = DB::getInstance();

    $check = $pdo->prepare("SELECT id FROM estabelecimentos WHERE email_login = ?");
    $check->execute([$input['email_login']]);
    if ($check->fetch()) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "E-mail já cadastrado."]);
        exit;
    }

    $token         = uuid4();
    $locationToken = uuid4();
    $hash          = password_hash($input['password'], PASSWORD_DEFAULT);
    $mkPassPlain   = (string) ($input['mikrotik_api_pass'] ?? '');
    $mkPassEnc     = $mkPassPlain !== '' ? encrypt_value($mkPassPlain) : null;
    $mkIp          = trim((string) ($input['mikrotik_ip'] ?? ''));
    $mkPort        = (int) ($input['mikrotik_port'] ?? 443);
    $mkUser        = trim((string) ($input['mikrotik_api_user'] ?? ''));
    $mkProfile     = trim((string) ($input['mikrotik_profile'] ?? 'hotspot-guest')) ?: 'hotspot-guest';
    $locNome       = trim((string) ($input['location_nome'] ?? '')) ?: trim((string) $input['nome']);
    $locTipo       = validar_location_tipo($input['location_tipo'] ?? 'restaurante');
    $locEndereco   = trim((string) ($input['location_endereco'] ?? ''));

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO estabelecimentos (
            cliente_token, nome, logo_url, email_login, password_hash,
            mikrotik_ip, mikrotik_port, mikrotik_api_user, mikrotik_api_pass, mikrotik_api_pass_encrypted, mikrotik_profile,
            cor_primaria, cor_secundaria, cor_fundo1, cor_fundo2, boas_vindas,
            lgpd_nome_empresa, lgpd_cnpj, lgpd_email_dpo, lgpd_url_politica, lgpd_texto_consentimento
        ) VALUES (
            :token, :nome, :logo_url, :email, :hash,
            :ip, :port, :api_user, '', :api_pass_enc, :profile,
            :cor1, :cor2, :fundo1, :fundo2, :boas_vindas,
            :lgpd_nome, :lgpd_cnpj, :lgpd_dpo, :lgpd_url, :lgpd_texto
        )
    ");

    $stmt->execute([
        ':token'        => $token,
        ':nome'         => trim((string) $input['nome']),
        ':logo_url'     => $logoUrl,
        ':email'        => trim((string) $input['email_login']),
        ':hash'         => $hash,
        ':ip'           => $mkIp,
        ':port'         => $mkPort,
        ':api_user'     => $mkUser,
        ':api_pass_enc' => $mkPassEnc,
        ':profile'      => $mkProfile,
        ':cor1'         => validar_hex($input['cor_primaria'] ?? '', '#6C63FF'),
        ':cor2'         => validar_hex($input['cor_secundaria'] ?? '', '#4CAF50'),
        ':fundo1'       => validar_hex($input['cor_fundo1'] ?? '', '#0f0f1a'),
        ':fundo2'       => validar_hex($input['cor_fundo2'] ?? '', '#1a1a3e'),
        ':boas_vindas'  => $input['boas_vindas'] ?? '',
        ':lgpd_nome'    => $input['lgpd_nome_empresa'] ?? '',
        ':lgpd_cnpj'    => $input['lgpd_cnpj'] ?? '',
        ':lgpd_dpo'     => $input['lgpd_email_dpo'] ?? '',
        ':lgpd_url'     => $input['lgpd_url_politica'] ?? '',
        ':lgpd_texto'   => $input['lgpd_texto_consentimento'] ?? '',
    ]);

    $estabId = (int) $pdo->lastInsertId();

    $stmtLoc = $pdo->prepare("
        INSERT INTO locations (
            estabelecimento_id, cliente_token, nome, tipo, endereco,
            mikrotik_ip, mikrotik_port, mikrotik_api_user, mikrotik_api_pass_encrypted, mikrotik_profile
        ) VALUES (
            :estab_id, :token, :nome, :tipo, :endereco,
            :ip, :port, :api_user, :api_pass_enc, :profile
        )
    ");
    $stmtLoc->execute([
        ':estab_id'     => $estabId,
        ':token'        => $locationToken,
        ':nome'         => $locNome,
        ':tipo'         => $locTipo,
        ':endereco'     => $locEndereco !== '' ? $locEndereco : null,
        ':ip'           => $mkIp,
        ':port'         => $mkPort,
        ':api_user'     => $mkUser,
        ':api_pass_enc' => $mkPassEnc,
        ':profile'      => $mkProfile,
    ]);
    $locationId = (int) $pdo->lastInsertId();

    write_audit_log($pdo, $estabId, 'superadmin', (int) $_SESSION['superadmin_id'], 'estabelecimento_create', [
        'location_id' => $locationId,
    ]);

    $pdo->commit();

    echo json_encode([
        "status"         => "success",
        "token"          => $locationToken,
        "estab_token"    => $token,
        "id"             => $estabId,
        "location_id"    => $locationId,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    log_internal_error('estabelecimento_create', $e);
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Erro ao criar estabelecimento."]);
}
