<?php
/**
 * config/app.php
 * Constantes centrais de domínio, CORS, contexto multi-tenant e helpers de auditoria.
 */

require_once __DIR__ . '/env.php';

/**
 * Bases configuráveis por ambiente (Sprint 10).
 * Usam PAINEL_BASE_URL / API_BASE_URL do ambiente, com padrão de produção.
 */
if (!defined('API_BASE_URL')) {
    $apiBaseEnv = trim((string) getenv('API_BASE_URL'));
    define('API_BASE_URL', rtrim($apiBaseEnv !== '' ? $apiBaseEnv : 'https://api.megatecnologias.com', '/'));
}
if (!defined('PAINEL_BASE_URL')) {
    $painelBaseEnv = trim((string) getenv('PAINEL_BASE_URL'));
    define('PAINEL_BASE_URL', rtrim($painelBaseEnv !== '' ? $painelBaseEnv : 'https://painel.megatecnologias.com', '/'));
}
unset($apiBaseEnv, $painelBaseEnv);

const CONSENT_VERSION    = '1.0';
const REVALIDATION_MONTHS = 6;
const MIN_LEAD_AGE_YEARS = 13;

/**
 * Aplica cabeçalhos CORS restritos com base em ALLOWED_ORIGINS.
 * Requisições sem header Origin (ex.: portal no MikroTik / cURL) não recebem bloqueio CORS
 * e seguem autenticadas por X-Auth-Token.
 */
function apply_cors_headers(string $methods = 'POST, OPTIONS', string $headers = 'Content-Type, X-Auth-Token'): void
{
    $rawOrigins = trim((string) getenv('ALLOWED_ORIGINS'));
    $allowed    = array_values(array_filter(array_map('trim', explode(',', $rawOrigins))));
    $origin     = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));

    if ($origin !== '' && in_array($origin, $allowed, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
    }

    header('Access-Control-Allow-Methods: ' . $methods);
    header('Access-Control-Allow-Headers: ' . $headers);
}

/**
 * Retorna o IP do cliente respeitando proxies reversos de forma segura.
 */
function get_client_ip(): string
{
    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
    if (strpos($ip, ',') !== false) {
        $ip = trim(explode(',', $ip)[0]);
    }
    return substr(trim((string) $ip), 0, 45);
}

/**
 * Retorna User-Agent truncado a 255 caracteres.
 */
function get_user_agent(): string
{
    return substr(trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 255);
}

/**
 * Valida formato de CPF (11 dígitos e dígitos verificadores).
 */
function is_valid_cpf(string $cpf): bool
{
    $digits = preg_replace('/\D/', '', $cpf) ?? '';
    if (strlen($digits) !== 11 || preg_match('/^(\d)\1{10}$/', $digits)) {
        return false;
    }

    for ($t = 9; $t < 11; $t++) {
        $sum = 0;
        for ($i = 0; $i < $t; $i++) {
            $sum += ((int) $digits[$i]) * (($t + 1) - $i);
        }
        $rem = ($sum * 10) % 11;
        if ($rem === 10 || $rem === 11) {
            $rem = 0;
        }
        if ((int) $digits[$t] !== $rem) {
            return false;
        }
    }

    return true;
}

/**
 * Normaliza e valida Instagram opcional (sem '@' inicial e sem espaços).
 * Retorna null se vazio, false se inválido, ou string limpa.
 */
function parse_instagram(?string $value): string|false|null
{
    $trimmed = trim((string) $value);
    if ($trimmed === '') {
        return null;
    }
    if (strpos($trimmed, '@') === 0 || preg_match('/\s/', $trimmed)) {
        return false;
    }
    if (!preg_match('/^[a-zA-Z0-9._]{1,100}$/', $trimmed)) {
        return false;
    }
    return $trimmed;
}

/**
 * Valida data de nascimento (YYYY-MM-DD) e idade mínima (13 anos).
 */
function is_valid_birthdate(?string $dateStr, int $minAge = MIN_LEAD_AGE_YEARS): bool
{
    $dateStr = trim((string) $dateStr);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
        return false;
    }

    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $dateStr);
    if (!$dt || $dt->format('Y-m-d') !== $dateStr) {
        return false;
    }

    $today = new DateTimeImmutable('today');
    if ($dt > $today) {
        return false;
    }

    return $dt->diff($today)->y >= $minAge;
}

/**
 * Valida gênero na lista fechada.
 */
function is_valid_gender(?string $gender): bool
{
    $allowed = ['feminino', 'masculino', 'outro', 'prefiro_nao_informar'];
    return in_array((string) $gender, $allowed, true);
}

/**
 * Verifica se o lead precisa de revalidação (> 6 meses desde a última atualização/cadastro).
 */
function lead_needs_revalidation(?string $dataAtualizacao, ?string $dataCadastro): bool
{
    $ref = $dataAtualizacao ?: $dataCadastro;
    if (!$ref) {
        return false;
    }
    try {
        $refDate = new DateTimeImmutable($ref);
        $limit   = (new DateTimeImmutable('now'))->modify('-' . REVALIDATION_MONTHS . ' months');
        return $refDate < $limit;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Resolve estabelecimento + location a partir do X-Auth-Token.
 * Prioriza locations.cliente_token e usa estabelecimentos.cliente_token como fallback.
 */
function resolve_token_context(PDO $pdo, string $token): ?array
{
    $stmtLoc = $pdo->prepare("
        SELECT
            e.id AS estabelecimento_id,
            e.nome AS estabelecimento_nome,
            e.lgpd_texto_consentimento,
            l.id AS location_id,
            l.nome AS location_nome,
            l.mikrotik_ip,
            l.mikrotik_port,
            l.mikrotik_api_user,
            l.mikrotik_api_pass_encrypted,
            '' AS mikrotik_api_pass,
            l.mikrotik_profile
        FROM locations l
        INNER JOIN estabelecimentos e ON e.id = l.estabelecimento_id
        WHERE l.cliente_token = :token AND l.ativo = 1 AND e.ativo = 1
        LIMIT 1
    ");
    $stmtLoc->execute([':token' => $token]);
    $row = $stmtLoc->fetch();
    if ($row) {
        return $row;
    }

    // Fallback para token legado no nível do estabelecimento
    $stmtEst = $pdo->prepare("
        SELECT
            e.id AS estabelecimento_id,
            e.nome AS estabelecimento_nome,
            e.lgpd_texto_consentimento,
            NULL AS location_id,
            e.nome AS location_nome,
            e.mikrotik_ip,
            e.mikrotik_port,
            e.mikrotik_api_user,
            e.mikrotik_api_pass_encrypted,
            e.mikrotik_api_pass,
            e.mikrotik_profile
        FROM estabelecimentos e
        WHERE e.cliente_token = :token AND e.ativo = 1
        LIMIT 1
    ");
    $stmtEst->execute([':token' => $token]);
    $est = $stmtEst->fetch();
    return $est ?: null;
}

/**
 * Descriptografa a senha da API MikroTik de uma linha de estabelecimento ou location.
 */
function resolve_mikrotik_password(array $row): string
{
    if (!empty($row['mikrotik_api_pass_encrypted'])) {
        $decrypted = decrypt_value($row['mikrotik_api_pass_encrypted']);
        return $decrypted ?? '';
    }
    return (string) ($row['mikrotik_api_pass'] ?? '');
}

/**
 * Registra uma linha na tabela audit_logs sem incluir dados sensíveis em texto puro.
 */
function write_audit_log(
    PDO $pdo,
    ?int $estabelecimentoId,
    string $atorTipo,
    ?int $atorId,
    string $acao,
    array $detalhes = []
): void {
    $stmt = $pdo->prepare("
        INSERT INTO audit_logs (estabelecimento_id, ator_tipo, ator_id, acao, detalhes, ip_address)
        VALUES (:estab_id, :ator_tipo, :ator_id, :acao, :detalhes, :ip)
    ");
    $stmt->execute([
        ':estab_id'  => $estabelecimentoId,
        ':ator_tipo' => $atorTipo,
        ':ator_id'   => $atorId,
        ':acao'      => $acao,
        ':detalhes'  => $detalhes ? json_encode($detalhes, JSON_UNESCAPED_UNICODE) : null,
        ':ip'        => get_client_ip(),
    ]);
}

/**
 * Gera UUID v4 criptograficamente seguro.
 */
function uuid4(): string
{
    $data    = random_bytes(16);
    $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
    $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

/**
 * Valida cor HEX (#RRGGBB) retornando fallback seguro caso inválida.
 */
function validar_hex(string $cor, string $fallback = '#6C63FF'): string
{
    return preg_match('/^#[0-9A-Fa-f]{6}$/', $cor) ? $cor : $fallback;
}

/**
 * Valida tipo de location permitido no modelo.
 */
function validar_location_tipo(?string $tipo): string
{
    $allowed = ['restaurante', 'loja', 'academia', 'clinica'];
    return in_array((string) $tipo, $allowed, true) ? (string) $tipo : 'restaurante';
}

/**
 * Processa upload opcional de logo para estabelecimentos.
 * Retorna ['ok' => bool, 'logo_url' => string, 'status' => int, 'message' => string].
 */
function handle_logo_upload(array $input, array $files): array
{
    $logoUrl  = trim((string) ($input['logo_url'] ?? ''));
    $logoType = (string) ($input['logo_type'] ?? 'url');

    if ($logoType !== 'file') {
        return ['ok' => true, 'logo_url' => $logoUrl, 'status' => 200, 'message' => ''];
    }

    if (!isset($files['logo_file'])) {
        return ['ok' => true, 'logo_url' => $logoUrl, 'status' => 200, 'message' => ''];
    }

    $file = $files['logo_file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return [
            'ok'       => false,
            'logo_url' => '',
            'status'   => 400,
            'message'  => 'Erro no upload do arquivo (Código: ' . $file['error'] . ')',
        ];
    }

    $allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml'];
    $maxSize      = 2 * 1024 * 1024;

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime, $allowedTypes, true) || $file['size'] > $maxSize) {
        return [
            'ok'       => false,
            'logo_url' => '',
            'status'   => 400,
            'message'  => 'Arquivo inválido ou muito grande. Use PNG, JPG, SVG ou WEBP até 2MB.',
        ];
    }

    $ext = $mime === 'image/svg+xml'
        ? 'svg'
        : strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION) ?: 'png');
    $filename = uuid4() . '.' . $ext;
    $dest     = __DIR__ . '/../uploads/logos/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return [
            'ok'       => false,
            'logo_url' => '',
            'status'   => 500,
            'message'  => 'Erro ao salvar arquivo no servidor. Verifique permissões da pasta uploads/logos.',
        ];
    }

    return ['ok' => true, 'logo_url' => '/uploads/logos/' . $filename, 'status' => 200, 'message' => ''];
}
