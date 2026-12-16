<?php
/**
 * api/v1/estabelecimento_update.php
 * Atualização de estabelecimentos com criptografia da senha MikroTik.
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
$id    = (int) ($input['id'] ?? 0);

$upload = handle_logo_upload($input, $_FILES);
if (!$upload['ok']) {
    http_response_code($upload['status']);
    echo json_encode(["status" => "error", "message" => $upload['message']]);
    exit;
}
$logoUrl = $upload['logo_url'];

if ($id <= 0 || empty($input['nome']) || empty($input['email_login'])) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "ID, nome e e-mail são obrigatórios."]);
    exit;
}

try {
    $pdo = DB::getInstance();

    $sql = "UPDATE estabelecimentos SET
                nome = :nome, logo_url = :logo_url, email_login = :email,
                mikrotik_ip = :ip, mikrotik_port = :port,
                mikrotik_api_user = :api_user, mikrotik_api_pass = '', mikrotik_profile = :profile,
                cor_primaria = :cor1, cor_secundaria = :cor2, cor_fundo1 = :fundo1, cor_fundo2 = :fundo2,
                boas_vindas = :boas_vindas,
                lgpd_nome_empresa = :lgpd_nome, lgpd_cnpj = :lgpd_cnpj,
                lgpd_email_dpo = :lgpd_dpo, lgpd_url_politica = :lgpd_url, lgpd_texto_consentimento = :lgpd_texto";

    $params = [
        ':id'          => $id,
        ':nome'        => trim((string) $input['nome']),
        ':logo_url'    => $logoUrl,
        ':email'       => trim((string) $input['email_login']),
        ':ip'          => trim((string) ($input['mikrotik_ip'] ?? '')),
        ':port'        => (int) ($input['mikrotik_port'] ?? 443),
        ':api_user'    => trim((string) ($input['mikrotik_api_user'] ?? '')),
        ':profile'     => trim((string) ($input['mikrotik_profile'] ?? 'hotspot-guest')) ?: 'hotspot-guest',
        ':cor1'        => validar_hex($input['cor_primaria'] ?? '', '#6C63FF'),
        ':cor2'        => validar_hex($input['cor_secundaria'] ?? '', '#4CAF50'),
        ':fundo1'      => validar_hex($input['cor_fundo1'] ?? '', '#0f0f1a'),
        ':fundo2'      => validar_hex($input['cor_fundo2'] ?? '', '#1a1a3e'),
        ':boas_vindas' => $input['boas_vindas'] ?? '',
        ':lgpd_nome'   => $input['lgpd_nome_empresa'] ?? '',
        ':lgpd_cnpj'   => $input['lgpd_cnpj'] ?? '',
        ':lgpd_dpo'    => $input['lgpd_email_dpo'] ?? '',
        ':lgpd_url'    => $input['lgpd_url_politica'] ?? '',
        ':lgpd_texto'  => $input['lgpd_texto_consentimento'] ?? '',
    ];

    $mkPassPlain = (string) ($input['mikrotik_api_pass'] ?? '');
    if ($mkPassPlain !== '') {
        $sql .= ", mikrotik_api_pass_encrypted = :api_pass_enc";
        $params[':api_pass_enc'] = encrypt_value($mkPassPlain);
    }

    if (!empty($input['password'])) {
        $sql .= ", password_hash = :hash";
        $params[':hash'] = password_hash($input['password'], PASSWORD_DEFAULT);
    }

    $sql .= " WHERE id = :id";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    write_audit_log($pdo, $id, 'superadmin', (int) $_SESSION['superadmin_id'], 'estabelecimento_update');

    echo json_encode(["status" => "success"]);
} catch (Throwable $e) {
    log_internal_error('estabelecimento_update', $e);
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Erro ao atualizar estabelecimento."]);
}
