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
 * Lista de origens oficiais configuradas em ALLOWED_ORIGINS (painel/superadmin/API).
 *
 * @return string[]
 */
function allowed_cors_origins(): array
{
    $rawOrigins = trim((string) getenv('ALLOWED_ORIGINS'));
    return array_values(array_filter(array_map('trim', explode(',', $rawOrigins))));
}

/**
 * Retorna true somente para origem http:// + IPv4 privado (gateway do MikroTik do cliente).
 * Aceita as faixas 10.0.0.0/8, 172.16.0.0/12 e 192.168.0.0/16, com porta opcional.
 * Nunca aceita https, domínio público, caminho, credenciais ou IP não privado.
 */
function is_private_gateway_origin(?string $origin): bool
{
    $origin = trim((string) $origin);
    if ($origin === '' || strlen($origin) > 100) {
        return false;
    }

    if (!preg_match('#^http://(\d{1,3}(?:\.\d{1,3}){3})(?::(\d{1,5}))?$#i', $origin, $m)) {
        return false;
    }

    if (isset($m[2]) && $m[2] !== '') {
        $port = (int) $m[2];
        if ($port < 1 || $port > 65535) {
            return false;
        }
    }

    $host = $m[1];
    if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
        return false;
    }

    $ipLong = ip2long($host);
    if ($ipLong === false) {
        return false;
    }

    $ranges = [
        [ip2long('10.0.0.0'), ip2long('10.255.255.255')],
        [ip2long('172.16.0.0'), ip2long('172.31.255.255')],
        [ip2long('192.168.0.0'), ip2long('192.168.255.255')],
    ];
    foreach ($ranges as [$start, $end]) {
        if ($ipLong >= $start && $ipLong <= $end) {
            return true;
        }
    }

    return false;
}

/**
 * CORS estrito para painel/superadmin e endpoints autenticados: somente ALLOWED_ORIGINS.
 * Requisições sem header Origin (ex.: cURL do MikroTik) não recebem bloqueio CORS.
 */
function apply_cors_headers(string $methods = 'POST, OPTIONS', string $headers = 'Content-Type, X-Auth-Token'): void
{
    $allowed = allowed_cors_origins();
    $origin  = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));

    if ($origin !== '') {
        header('Vary: Origin');
        if (in_array($origin, $allowed, true)) {
            header('Access-Control-Allow-Origin: ' . $origin);
        }
    }

    header('Access-Control-Allow-Methods: ' . $methods);
    header('Access-Control-Allow-Headers: ' . $headers);
}

/**
 * CORS dos endpoints públicos chamados pelo portal captivo.
 * Aceita origem http:// + IP privado (gateway MikroTik do cliente) ou origem oficial
 * em ALLOWED_ORIGINS, refletindo exatamente a origem recebida. Sem credenciais.
 */
function apply_portal_cors_headers(string $methods = 'POST, OPTIONS', string $headers = 'Content-Type, X-Auth-Token'): void
{
    $allowed = allowed_cors_origins();
    $origin  = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));

    if ($origin !== '') {
        header('Vary: Origin');
        if (in_array($origin, $allowed, true) || is_private_gateway_origin($origin)) {
            header('Access-Control-Allow-Origin: ' . $origin);
        }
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
 * Registra um erro interno no log do servidor (PHP error_log) e, quando possível,
 * em logs/app.log (fora do alcance da web, com rotação simples em ~1 MB).
 *
 * Nunca expõe o detalhe ao visitante e nunca grava CPF/token/senha: sequências de
 * 11 dígitos são mascaradas como defesa extra. Use no catch que responde 500.
 */
function log_internal_error(string $context, Throwable $e): void
{
    $message = sprintf(
        '[MegaHotspot] %s: %s: %s (%s:%d)',
        $context,
        get_class($e),
        $e->getMessage(),
        basename($e->getFile()),
        $e->getLine()
    );
    $message = preg_replace('/\b\d{11}\b/', '***', $message) ?? $message;

    error_log($message);

    $dir = dirname(__DIR__) . '/logs';
    if (!is_dir($dir) || !is_writable($dir)) {
        return;
    }

    $path = $dir . '/app.log';
    if (is_file($path) && @filesize($path) > 1048576) {
        @rename($path, $path . '.1');
    }
    @file_put_contents($path, '[' . gmdate('c') . '] ' . $message . "\n", FILE_APPEND | LOCK_EX);
}

/**
 * Identifica violação do índice único de username (MySQL 1062 / SQLite UNIQUE).
 * Usado para repetir a geração com sufixo em caso de concorrência entre pulls.
 */
function is_duplicate_key_error(Throwable $e): bool
{
    if ($e instanceof PDOException && isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1062) {
        return true;
    }

    $message = $e->getMessage();
    if (stripos($message, 'Duplicate entry') !== false
        && stripos($message, 'uq_leads_estab_location_username') !== false) {
        return true;
    }

    return stripos($message, 'UNIQUE constraint failed: leads.') !== false;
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
 * Valida URL de redirecionamento pós-login.
 * Retorna null se vazia, false se inválida, ou a URL limpa (somente http/https).
 */
function parse_redirect_url(?string $value): string|false|null
{
    $url = trim((string) $value);
    if ($url === '') {
        return null;
    }
    if (strlen($url) > 500 || preg_match('/[\x00-\x1F\x7F\s]/', $url)) {
        return false;
    }

    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return false;
    }
    $scheme = strtolower((string) $parts['scheme']);
    if ($scheme !== 'http' && $scheme !== 'https') {
        return false;
    }
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }

    return $url;
}

/**
 * Normaliza o primeiro nome para o username do hotspot:
 * minúsculas, sem acento, somente letras a-z. Fallback "cliente" se ficar vazio.
 */
function normalize_username_first_name(string $nome): string
{
    $trimmed = trim($nome);
    $parts   = preg_split('/\s+/u', $trimmed) ?: [];
    $first   = (string) ($parts[0] ?? '');

    $map = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n', 'ý' => 'y', 'ÿ' => 'y',
        'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A',
        'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
        'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I',
        'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O',
        'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U',
        'Ç' => 'C', 'Ñ' => 'N', 'Ý' => 'Y', 'Ÿ' => 'Y',
    ];
    $ascii = strtr($first, $map);
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $ascii);
        if (is_string($converted)) {
            $ascii = $converted;
        }
    }
    $letters = preg_replace('/[^a-z]/', '', strtolower($ascii)) ?? '';
    if ($letters === '') {
        $letters = 'cliente';
    }
    return substr($letters, 0, 40);
}

/**
 * Gera username do hotspot: primeiro nome normalizado + 4 últimos dígitos do WhatsApp,
 * com sufixo numérico sequencial (2, 3, ...) em caso de colisão.
 *
 * Escopo da unicidade: a unidade (location_id) quando o token é da unidade. Quando
 * `$locationId` é NULL (token legado do estabelecimento), a unicidade é do
 * estabelecimento inteiro, porque o mesmo roteador recebe leads de todas as unidades
 * nesse modo — evita o roteador criar dois usuários com o mesmo nome e senhas diferentes.
 */
function generate_hotspot_username(
    PDO $pdo,
    int $estabelecimentoId,
    ?int $locationId,
    string $nome,
    string $whatsapp,
    ?int $ignoreLeadId = null
): string {
    $digits = preg_replace('/\D/', '', $whatsapp) ?? '';
    $last4  = substr($digits, -4);
    if (strlen($last4) < 4) {
        $last4 = str_pad($last4, 4, '0', STR_PAD_LEFT);
    }
    $base = normalize_username_first_name($nome) . $last4;

    $sql    = "SELECT hotspot_username FROM leads WHERE estabelecimento_id = :estab";
    $params = [':estab' => $estabelecimentoId];
    if ($locationId !== null) {
        $sql .= " AND location_id = :loc";
        $params[':loc'] = $locationId;
    }
    if ($ignoreLeadId !== null && $ignoreLeadId > 0) {
        $sql .= " AND id <> :ignore_id";
        $params[':ignore_id'] = $ignoreLeadId;
    }
    $sql .= " AND hotspot_username IS NOT NULL AND TRIM(hotspot_username) <> ''";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $used = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $existingUsername) {
        // TRIM/case: o índice único do MySQL (utf8mb4_unicode_ci) ignora caixa e
        // espaços à direita; normalizar aqui evita colisão 1062 em dados legados.
        $normalized = strtolower(trim((string) $existingUsername));
        if ($normalized !== '') {
            $used[$normalized] = true;
        }
    }

    if (!isset($used[strtolower($base)])) {
        return $base;
    }

    for ($i = 2; $i < 100000; $i++) {
        $candidate = $base . $i;
        if (!isset($used[strtolower($candidate)])) {
            return $candidate;
        }
    }

    return $base . bin2hex(random_bytes(3));
}

/**
 * Username legado (leads já sincronizados antes da Sprint 11): CPF em texto claro?
 * Nunca persiste o CPF no username; descriptografa apenas em memória para login de retorno.
 */
function legacy_lead_cpf_username(array $lead): ?string
{
    if (empty($lead['cpf_encrypted']) || !function_exists('decrypt_value')) {
        return null;
    }
    try {
        $decrypted = decrypt_value((string) $lead['cpf_encrypted']);
    } catch (Throwable $e) {
        return null;
    }
    $cpf = preg_replace('/\D/', '', (string) $decrypted) ?? '';
    return strlen($cpf) === 11 ? $cpf : null;
}

/**
 * Garante que um lead tenha hotspot_username persistido (gera e salva se ainda for legado).
 *
 * O pull do MikroTik pode rodar em paralelo (scheduler + execução manual). Se duas
 * requisições gerarem o mesmo username para leads diferentes da mesma unidade, o
 * índice único `uq_leads_estab_location_username` rejeita a segunda gravação (1062).
 * Aqui a colisão é tratada com novo sufixo em vez de virar HTTP 500. Ao final,
 * devolve o valor realmente persistido (inclusive se outra requisição gravou antes).
 */
function ensure_lead_hotspot_username(PDO $pdo, array $lead): string
{
    $existing = trim((string) ($lead['hotspot_username'] ?? ''));
    if ($existing !== '') {
        return $existing;
    }

    $leadId  = (int) ($lead['id'] ?? 0);
    $estabId = (int) ($lead['estabelecimento_id'] ?? 0);
    $locId   = isset($lead['location_id']) && $lead['location_id'] !== null ? (int) $lead['location_id'] : null;

    $username = generate_hotspot_username(
        $pdo,
        $estabId,
        $locId,
        (string) ($lead['nome'] ?? ''),
        (string) ($lead['whatsapp'] ?? ''),
        $leadId > 0 ? $leadId : null
    );

    if ($leadId <= 0) {
        return $username;
    }

    $stmtUpdate = $pdo->prepare("
        UPDATE leads SET hotspot_username = :username
        WHERE id = :id AND (hotspot_username IS NULL OR TRIM(hotspot_username) = '')
    ");

    $persisted = false;
    $baseUser  = $username;
    for ($attempt = 0; $attempt < 6; $attempt++) {
        try {
            $stmtUpdate->execute([':username' => $username, ':id' => $leadId]);
            $persisted = true;
            break;
        } catch (Throwable $e) {
            if (!is_duplicate_key_error($e)) {
                throw $e;
            }
            // Outra requisição gravou o mesmo username: tenta o próximo sufixo.
            $username = $baseUser . ($attempt + 2);
        }
    }

    // Se outra requisição persistiu primeiro (ou a linha já tinha valor), usa o valor do banco.
    $stmtRead = $pdo->prepare("SELECT hotspot_username FROM leads WHERE id = :id");
    $stmtRead->execute([':id' => $leadId]);
    $current = trim((string) $stmtRead->fetchColumn());
    if ($current !== '') {
        return $current;
    }

    return $persisted ? $username : '';
}

/**
 * Resolve o username de login de um lead: novo username persistido; para lead antigo
 * já sincronizado sem hotspot_username, usa o CPF legado em memória.
 */
function resolve_lead_login_username(PDO $pdo, array $lead): string
{
    $existing = trim((string) ($lead['hotspot_username'] ?? ''));
    if ($existing !== '') {
        return $existing;
    }
    if (($lead['mikrotik_sync_status'] ?? '') === 'synced') {
        $legacy = legacy_lead_cpf_username($lead);
        if ($legacy !== null) {
            return $legacy;
        }
    }
    return ensure_lead_hotspot_username($pdo, $lead);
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
 * Retorna a única unidade ativa do estabelecimento (ou null se houver 0 ou 2+).
 * Usado no fallback do token legado do estabelecimento: com uma única unidade, o
 * lead nasce nela em vez de ficar com location_id NULL ("Padrão" no painel).
 */
function establishment_single_active_location(PDO $pdo, int $estabelecimentoId): ?array
{
    $stmt = $pdo->prepare("
        SELECT id, nome, cliente_token, mikrotik_ip, mikrotik_port, mikrotik_api_user,
               mikrotik_api_pass_encrypted, mikrotik_profile, redirect_url
        FROM locations
        WHERE estabelecimento_id = :estab AND ativo = 1
        ORDER BY id ASC
        LIMIT 2
    ");
    $stmt->execute([':estab' => $estabelecimentoId]);
    $rows = $stmt->fetchAll();
    return count($rows) === 1 ? $rows[0] : null;
}

/**
 * Resolve estabelecimento + location a partir do X-Auth-Token.
 *
 * Prioriza `locations.cliente_token`. O token legado do estabelecimento continua
 * aceito, mas quando o estabelecimento tem exatamente uma unidade ativa o contexto
 * assume essa unidade (inclusive configuração MikroTik/redirect), para que o lead
 * seja criado na unidade correta. Com 0 ou 2+ unidades, mantém location_id NULL.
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
            l.mikrotik_profile,
            l.redirect_url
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
            e.mikrotik_profile,
            NULL AS redirect_url
        FROM estabelecimentos e
        WHERE e.cliente_token = :token AND e.ativo = 1
        LIMIT 1
    ");
    $stmtEst->execute([':token' => $token]);
    $est = $stmtEst->fetch();
    if (!$est) {
        return null;
    }

    $single = establishment_single_active_location($pdo, (int) $est['estabelecimento_id']);
    if ($single !== null) {
        $est['location_id']   = (int) $single['id'];
        $est['location_nome'] = (string) $single['nome'];

        // Se a unidade já tem MikroTik próprio configurado, usa o bloco dela
        // (ip/porta/usuário/senha/profile). Sem IP, mantém o do estabelecimento,
        // que é como os setups legados de unidade única funcionam.
        if (trim((string) ($single['mikrotik_ip'] ?? '')) !== '') {
            $est['mikrotik_ip']                 = $single['mikrotik_ip'];
            $est['mikrotik_port']               = (int) $single['mikrotik_port'];
            $est['mikrotik_api_user']           = $single['mikrotik_api_user'];
            $est['mikrotik_api_pass_encrypted'] = $single['mikrotik_api_pass_encrypted'];
            if (trim((string) ($single['mikrotik_profile'] ?? '')) !== '') {
                $est['mikrotik_profile'] = $single['mikrotik_profile'];
            }
        }
        if (!empty($single['redirect_url'])) {
            $est['redirect_url'] = $single['redirect_url'];
        }
    }

    return $est;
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
