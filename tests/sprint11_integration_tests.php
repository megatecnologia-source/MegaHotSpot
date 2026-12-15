<?php
/**
 * tests/sprint11_integration_tests.php
 * Testes de integração da Sprint 11 contra um servidor PHP + MySQL de desenvolvimento.
 *
 * Executar com o servidor da aplicação no ar (ex.: php -S 127.0.0.1:8080 -t .)
 * e variáveis DB_HOST/DB_NAME/DB_USER/DB_PASS/APP_ENCRYPTION_KEY/ALLOWED_ORIGINS definidas:
 *
 *   TEST_BASE_URL=http://127.0.0.1:8080 php tests/sprint11_integration_tests.php
 *
 * O script cria dados próprios (estabelecimento/unidade com tokens UUID aleatórios)
 * e não apaga dados existentes.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/crypto.php';
require_once __DIR__ . '/../config/db.php';

$baseUrl = rtrim((string) (getenv('TEST_BASE_URL') ?: 'http://127.0.0.1:8080'), '/');
$passed  = 0;
$failed  = 0;

function it_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

function it_cpf(string $base9): string
{
    $digits = preg_replace('/\D/', '', $base9) ?? '';
    for ($t = 9; $t < 11; $t++) {
        $sum = 0;
        for ($i = 0; $i < $t; $i++) {
            $sum += ((int) $digits[$i]) * (($t + 1) - $i);
        }
        $rem = ($sum * 10) % 11;
        if ($rem === 10 || $rem === 11) {
            $rem = 0;
        }
        $digits .= (string) $rem;
    }
    return $digits;
}

/**
 * @return array{status:int,headers:array<string,string>,body:string}
 */
function it_http(
    string $method,
    string $url,
    array $headers = [],
    ?string $body = null,
    ?string $cookieFile = null
): array {
    $ch = curl_init($url);
    $respHeaders = [];
    $headerLines = [];

    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$respHeaders, &$headerLines): int {
            $trimmed = trim($line);
            if ($trimmed !== '' && strpos($trimmed, ':') !== false) {
                [$name, $value] = explode(':', $trimmed, 2);
                $headerLines[] = $trimmed;
                $respHeaders[strtolower(trim($name))] = trim($value);
            }
            return strlen($line);
        },
    ]);

    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    if ($cookieFile !== null) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }

    $respBody = curl_exec($ch);
    $status   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err      = curl_error($ch);
    curl_close($ch);

    if ($respBody === false) {
        throw new RuntimeException("cURL falhou ({$method} {$url}): {$err}");
    }

    $respHeaders['_lines'] = implode("\n", $headerLines);

    return ['status' => $status, 'headers' => $respHeaders, 'body' => (string) $respBody];
}

function it_json(string $method, string $url, array $payload, ?string $cookieFile = null, array $extraHeaders = []): array
{
    $headers = array_merge(['Content-Type: application/json'], $extraHeaders);
    $res = it_http($method, $url, $headers, json_encode($payload), $cookieFile);
    $decoded = json_decode($res['body'], true);
    $res['json'] = is_array($decoded) ? $decoded : null;
    return $res;
}

function it_form(string $url, array $fields, string $cookieFile, array $extraHeaders = []): array
{
    $res = it_http(
        'POST',
        $url,
        array_merge(['Content-Type: application/x-www-form-urlencoded'], $extraHeaders),
        http_build_query($fields),
        $cookieFile
    );
    $decoded = json_decode($res['body'], true);
    $res['json'] = is_array($decoded) ? $decoded : null;
    return $res;
}

$pdo = DB::getInstance();

// Pré-requisito: migrations aplicadas (colunas novas existem)
$hasUsername = (bool) $pdo->query("SHOW COLUMNS FROM leads LIKE 'hotspot_username'")->fetch();
$hasRedirect = (bool) $pdo->query("SHOW COLUMNS FROM locations LIKE 'redirect_url'")->fetch();
if (!$hasUsername || !$hasRedirect) {
    fwrite(STDERR, "Migrations da Sprint 11 não aplicadas (hotspot_username/redirect_url ausentes).\n");
    exit(2);
}

// -----------------------------------------------------------------------------
// Seed isolado por execução
// -----------------------------------------------------------------------------
$suffix = bin2hex(random_bytes(4));
$estabToken = uuid4();
$locToken   = uuid4();
$loc2Token  = uuid4();
$estabEmail = "s11-{$suffix}@example.test";
$estabPass  = 'SenhaTeste11!';
$estabHash  = password_hash($estabPass, PASSWORD_DEFAULT);
$superEmail = "s11-super-{$suffix}@example.test";
$superPass  = 'SuperTeste11!';
$superHash  = password_hash($superPass, PASSWORD_DEFAULT);

$stmt = $pdo->prepare("
    INSERT INTO estabelecimentos (cliente_token, nome, email_login, password_hash, ativo)
    VALUES (?, ?, ?, ?, 1)
");
$stmt->execute([$estabToken, "Estabelecimento S11 {$suffix}", $estabEmail, $estabHash]);
$estabId = (int) $pdo->lastInsertId();

$stmt = $pdo->prepare("
    INSERT INTO estabelecimentos (cliente_token, nome, email_login, password_hash, ativo)
    VALUES (?, ?, ?, ?, 1)
");
$stmt->execute([uuid4(), "Estabelecimento S11 B {$suffix}", "s11b-{$suffix}@example.test", $estabHash]);
$estab2Id = (int) $pdo->lastInsertId();

$stmt = $pdo->prepare("
    INSERT INTO locations (
        estabelecimento_id, cliente_token, nome, tipo, mikrotik_ip, mikrotik_port,
        mikrotik_api_user, mikrotik_profile, redirect_url, ativo
    ) VALUES (?, ?, ?, 'restaurante', '', 443, '', 'hotspot-guest', ?, 1)
");
$stmt->execute([$estabId, $locToken, 'Unidade S11', 'https://example.com/promo']);
$locId = (int) $pdo->lastInsertId();

$stmt = $pdo->prepare("
    INSERT INTO locations (
        estabelecimento_id, cliente_token, nome, tipo, mikrotik_ip, mikrotik_port,
        mikrotik_api_user, mikrotik_profile, redirect_url, ativo
    ) VALUES (?, ?, ?, 'restaurante', '', 443, '', 'hotspot-guest', NULL, 1)
");
$stmt->execute([$estab2Id, $loc2Token, 'Unidade S11 B']);
$loc2Id = (int) $pdo->lastInsertId();

$stmt = $pdo->prepare("
    INSERT INTO superadmins (email, password_hash, must_change_password)
    VALUES (?, ?, 0)
");
$stmt->execute([$superEmail, $superHash]);
$superId = (int) $pdo->lastInsertId();

$testBirth = (new DateTimeImmutable('-25 years'))->format('Y-m-d');
$locUrl    = "{$baseUrl}/api/v1";
$cookieAdmin = tempnam(sys_get_temp_dir(), 's11_admin_');
$cookieSuper = tempnam(sys_get_temp_dir(), 's11_super_');

try {
    // -------------------------------------------------------------------------
    // 1. CORS: preflight dos endpoints públicos do portal + painel negado
    // -------------------------------------------------------------------------
    $portalEndpoints = [
        'sync.php'        => 'POST',
        'sync_status.php' => 'GET',
        'visit.php'       => 'POST',
        'mac_check.php'   => 'POST',
    ];

    foreach ($portalEndpoints as $endpoint => $reqMethod) {
        foreach (['http://172.16.0.1' . ($endpoint === 'sync.php' ? '' : '')] as $origin) {
            $res = it_http('OPTIONS', "{$locUrl}/{$endpoint}", [
                "Origin: {$origin}",
                "Access-Control-Request-Method: {$reqMethod}",
                'Access-Control-Request-Headers: content-type,x-auth-token',
            ]);
            it_assert($res['status'] === 204, "CORS preflight {$endpoint} responde 204 ({$origin})");
            it_assert(($res['headers']['access-control-allow-origin'] ?? '') === $origin, "CORS {$endpoint} reflete Origin privado ({$origin})");
            it_assert(stripos($res['headers']['vary'] ?? '', 'Origin') !== false, "CORS {$endpoint} envia Vary: Origin");
            it_assert(!isset($res['headers']['access-control-allow-credentials']), "CORS {$endpoint} sem Allow-Credentials");
            it_assert(($res['headers']['access-control-allow-origin'] ?? '') !== '*', "CORS {$endpoint} sem wildcard");
            it_assert(strpos(strtolower($res['headers']['access-control-allow-headers'] ?? ''), 'content-type') !== false, "CORS {$endpoint} permite Content-Type");
        }
    }

    foreach (['http://192.168.88.1', 'http://10.0.0.1', 'http://10.20.30.40:8080'] as $origin) {
        $res = it_http('OPTIONS', "{$locUrl}/sync.php", [
            "Origin: {$origin}",
            'Access-Control-Request-Method: POST',
            'Access-Control-Request-Headers: content-type',
        ]);
        it_assert($res['status'] === 204 && ($res['headers']['access-control-allow-origin'] ?? '') === $origin, "CORS sync.php libera {$origin}");
    }

    $res = it_http('OPTIONS', "{$locUrl}/sync.php", [
        'Origin: https://site-qualquer.example',
        'Access-Control-Request-Method: POST',
        'Access-Control-Request-Headers: content-type',
    ]);
    it_assert($res['status'] === 204, 'CORS preflight origem pública responde 204');
    it_assert(!isset($res['headers']['access-control-allow-origin']), 'CORS sync.php nega origem pública');

    foreach (['https://site-qualquer.example', 'http://172.16.0.1'] as $origin) {
        $res = it_http('GET', "{$locUrl}/leads.php", ["Origin: {$origin}"]);
        it_assert(!isset($res['headers']['access-control-allow-origin']), "Endpoint de painel não recebe ACAO para {$origin}");
    }

    // -------------------------------------------------------------------------
    // 2. Cadastro com CPF começando por zero (string 11 dígitos) -> pull -> confirm
    // -------------------------------------------------------------------------
    $cpfZero = it_cpf('012345678');
    it_assert($cpfZero === '01234567890', 'CPF de teste começa por zero (01234567890)');

    $resSync1 = it_json('POST', "{$locUrl}/sync.php", [
        'nome' => 'Emanuel Zero',
        'cpf' => '012.345.678-90',
        'whatsapp' => '11999994737',
        'email' => 'emanuel.zero@example.test',
        'data_nascimento' => $testBirth,
        'genero' => 'masculino',
        'consent' => true,
        'senha_hotspot' => '4737',
        'mac' => 'AA:BB:CC:DD:EE:01',
        'ip' => '172.16.0.10',
    ], null, ["X-Auth-Token: {$locToken}"]);

    it_assert($resSync1['status'] === 201, 'sync com CPF zero retorna 201');
    it_assert(($resSync1['json']['status'] ?? '') === 'success', 'sync CPF zero status success');
    it_assert(($resSync1['json']['username'] ?? '') === 'emanuel4737', 'sync CPF zero gera username emanuel4737');
    it_assert(($resSync1['json']['redirect_url'] ?? null) === 'https://example.com/promo', 'sync retorna redirect_url da unidade');
    it_assert(strpos($resSync1['body'], '01234567890') === false, 'sync não expõe CPF completo na resposta');
    it_assert(strpos($resSync1['body'], '"username":"emanuel4737"') !== false, 'JSON do sync traz username como string');

    $lead1Id = (int) ($resSync1['json']['lead_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT * FROM leads WHERE id = ?');
    $stmt->execute([$lead1Id]);
    $lead1 = $stmt->fetch();
    it_assert($lead1 !== false, 'lead 1 persistido');
    it_assert((string) $lead1['hotspot_username'] === 'emanuel4737', 'hotspot_username persistido');
    it_assert((string) $lead1['cpf_last4'] === '7890', 'cpf_last4 preservado');
    it_assert((string) $lead1['cpf_hash'] === hash('sha256', '01234567890'), 'cpf_hash do CPF com zero inicial');
    it_assert(decrypt_value((string) $lead1['cpf_encrypted']) === '01234567890', 'cpf_encrypted preserva zero inicial');
    it_assert((string) $lead1['cpf'] === '***.***.***-7890', 'CPF no banco permanece mascarado');
    it_assert((string) $lead1['mikrotik_sync_status'] === 'pending', 'lead 1 inicia pending');

    $resPend1 = it_http('GET', "{$locUrl}/pending_users.php", ["X-Auth-Token: {$locToken}"]);
    it_assert($resPend1['status'] === 200, 'pending_users responde 200');
    it_assert(strpos($resPend1['body'], '"username":"emanuel4737"') !== false, 'pending_users devolve username como string JSON');
    $pend1 = json_decode($resPend1['body'], true);
    it_assert(($pend1['total'] ?? -1) === 1, 'pending_users total 1');
    it_assert(($pend1['usuarios'][0]['password'] ?? '') === '4737', 'pending_users devolve senha 4 dígitos do WhatsApp');

    $resConf1 = it_json('POST', "{$locUrl}/confirm_sync.php", ['usernames' => ['emanuel4737']], null, ["X-Auth-Token: {$locToken}"]);
    it_assert($resConf1['status'] === 200, 'confirm_sync responde 200');
    it_assert(($resConf1['json']['updated'] ?? -1) === 1 && ($resConf1['json']['rejected'] ?? -1) === 0, 'confirm_sync confirma 1 username novo');

    $resPendAfter = it_http('GET', "{$locUrl}/pending_users.php", ["X-Auth-Token: {$locToken}"]);
    $pendAfter = json_decode($resPendAfter['body'], true);
    it_assert(($pendAfter['total'] ?? -1) === 0, 'pending_users zera após confirmação (sem loop)');

    $hashZero = hash('sha256', $cpfZero);
    $resStatus1 = it_http('GET', "{$locUrl}/sync_status.php?cpf_hash={$hashZero}", ["X-Auth-Token: {$locToken}"]);
    $status1 = json_decode($resStatus1['body'], true);
    it_assert(($status1['status'] ?? '') === 'synced', 'sync_status marca synced');
    it_assert(($status1['username'] ?? '') === 'emanuel4737', 'sync_status devolve username');
    it_assert(($status1['redirect_url'] ?? null) === 'https://example.com/promo', 'sync_status devolve redirect_url');

    // Confirmar username desconhecido -> rejected sem vazar CPF
    $resConfRej = it_json('POST', "{$locUrl}/confirm_sync.php", ['usernames' => ['../invalido']], null, ["X-Auth-Token: {$locToken}"]);
    it_assert(($resConfRej['json']['rejected'] ?? -1) === 1 && ($resConfRej['json']['updated'] ?? -1) === 0, 'confirm_sync rejeita username inválido');
    it_assert(strpos($resConfRej['body'], $cpfZero) === false, 'confirm_sync não expõe CPF completo');

    // -------------------------------------------------------------------------
    // 3. Dois clientes com mesmo primeiro nome e colisão de username
    // -------------------------------------------------------------------------
    $cpf2 = it_cpf('529982247');
    $resSync2 = it_json('POST', "{$locUrl}/sync.php", [
        'nome' => 'Emanuel Outro',
        'cpf' => $cpf2,
        'whatsapp' => '11988884737',
        'data_nascimento' => $testBirth,
        'genero' => 'outro',
        'consent' => true,
        'senha_hotspot' => '4737',
        'mac' => 'AA:BB:CC:DD:EE:02',
        'ip' => '172.16.0.11',
    ], null, ["X-Auth-Token: {$locToken}"]);
    it_assert($resSync2['status'] === 201, 'segundo Emanuel cadastra 201');
    it_assert(($resSync2['json']['username'] ?? '') === 'emanuel47372', 'colisão gera sufixo numérico emanuel47372');
    $lead2Id = (int) ($resSync2['json']['lead_id'] ?? 0);

    $resPend2 = it_http('GET', "{$locUrl}/pending_users.php", ["X-Auth-Token: {$locToken}"]);
    $pend2 = json_decode($resPend2['body'], true);
    it_assert(($pend2['total'] ?? -1) === 1 && ($pend2['usuarios'][0]['username'] ?? '') === 'emanuel47372', 'pending_users inclui username com sufixo');

    $resConf2 = it_json('POST', "{$locUrl}/confirm_sync.php", ['usernames' => ['emanuel47372']], null, ["X-Auth-Token: {$locToken}"]);
    it_assert(($resConf2['json']['updated'] ?? -1) === 1, 'confirm_sync confirma username com sufixo');

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM leads WHERE estabelecimento_id = ? AND location_id = ? AND LOWER(hotspot_username) IN (?, ?)');
    $stmt->execute([$estabId, $locId, 'emanuel4737', 'emanuel47372']);
    it_assert((int) $stmt->fetchColumn() === 2, 'dois clientes com mesmo primeiro nome coexistem');

    // Terceiro Emanuel mesmo sufixo -> sufixo 3
    $cpf3 = it_cpf('111444777');
    $resSync3 = it_json('POST', "{$locUrl}/sync.php", [
        'nome' => 'Emanuel Terceiro',
        'cpf' => $cpf3,
        'whatsapp' => '11977774737',
        'data_nascimento' => $testBirth,
        'genero' => 'masculino',
        'consent' => true,
        'senha_hotspot' => '4737',
    ], null, ["X-Auth-Token: {$locToken}"]);
    it_assert(($resSync3['json']['username'] ?? '') === 'emanuel47373', 'terceira colisão sequencial gera emanuel47373');
    $lead3Id = (int) ($resSync3['json']['lead_id'] ?? 0);
    it_json('POST', "{$locUrl}/confirm_sync.php", ['usernames' => ['emanuel47373']], null, ["X-Auth-Token: {$locToken}"]);

    // -------------------------------------------------------------------------
    // 4. Login de retorno (mac_check com CPF zero + visit por username)
    // -------------------------------------------------------------------------
    $resMac = it_json('POST', "{$locUrl}/mac_check.php", [
        'cpf' => '01234567890',
        'mac' => 'AA:BB:CC:DD:EE:01',
    ], null, ["X-Auth-Token: {$locToken}"]);
    it_assert($resMac['status'] === 200, 'mac_check responde 200');
    it_assert(($resMac['json']['known'] ?? false) === true && ($resMac['json']['eligible'] ?? false) === true, 'mac_check reconhece lead CPF zero');
    it_assert(($resMac['json']['username'] ?? '') === 'emanuel4737', 'mac_check devolve username resolvido');
    it_assert(($resMac['json']['redirect_url'] ?? null) === 'https://example.com/promo', 'mac_check devolve redirect_url');
    it_assert(strpos($resMac['body'], $cpfZero) === false, 'mac_check não expõe CPF completo');

    // Afasta a visita do cadastro para o visit.php registrar uma nova visita de retorno
    $pdo->prepare('UPDATE visits SET started_at = DATE_SUB(NOW(), INTERVAL 5 MINUTE) WHERE lead_id = ?')->execute([$lead1Id]);
    $resVisit = it_json('POST', "{$locUrl}/visit.php", [
        'username' => 'emanuel4737',
        'mac' => 'AA:BB:CC:DD:EE:01',
        'ip' => '172.16.0.12',
        'source' => 'return',
    ], null, ["X-Auth-Token: {$locToken}"]);
    it_assert($resVisit['status'] === 201, 'visit por username novo retorna 201');
    it_assert(($resVisit['json']['deduplicated'] ?? true) === false, 'visit de retorno não é duplicada');

    // -------------------------------------------------------------------------
    // 5. Compatibilidade com leads legados (synced com CPF e pending sem username)
    // -------------------------------------------------------------------------
    $legacyCpf = it_cpf('098765432');
    $stmt = $pdo->prepare("
        INSERT INTO leads (
            estabelecimento_id, location_id, cpf, cpf_encrypted, cpf_last4, cpf_hash,
            hotspot_username, nome, whatsapp, senha_hotspot_encrypted, mikrotik_sync_status,
            mikrotik_synced_at, data_cadastro, data_atualizacao
        ) VALUES (?, ?, ?, ?, ?, ?, NULL, 'Legado Sincronizado', '11955554444', ?, 'synced', NOW(), NOW(), NOW())
    ");
    $stmt->execute([
        $estabId, $locId, mask_cpf(cpf_last4($legacyCpf)), encrypt_value($legacyCpf),
        cpf_last4($legacyCpf), hash_cpf($legacyCpf), encrypt_value('4444'),
    ]);
    $legacyId = (int) $pdo->lastInsertId();

    $resLegacyMac = it_json('POST', "{$locUrl}/mac_check.php", ['cpf' => $legacyCpf], null, ["X-Auth-Token: {$locToken}"]);
    it_assert(($resLegacyMac['json']['username'] ?? '') === $legacyCpf, 'lead legado synced usa CPF em memória como username');
    $stmt = $pdo->prepare('SELECT hotspot_username FROM leads WHERE id = ?');
    $stmt->execute([$legacyId]);
    it_assert($stmt->fetchColumn() === null, 'lead legado synced não grava CPF em hotspot_username');

    $pdo->prepare('UPDATE visits SET started_at = DATE_SUB(NOW(), INTERVAL 5 MINUTE) WHERE lead_id = ?')->execute([$legacyId]);
    $resLegacyVisit = it_json('POST', "{$locUrl}/visit.php", ['username' => $legacyCpf, 'source' => 'return'], null, ["X-Auth-Token: {$locToken}"]);
    it_assert($resLegacyVisit['status'] === 201, 'visit aceita username legado (CPF 11 dígitos)');

    $legacyPendingCpf = it_cpf('012345679');
    $stmt = $pdo->prepare("
        INSERT INTO leads (
            estabelecimento_id, location_id, cpf, cpf_encrypted, cpf_last4, cpf_hash,
            hotspot_username, nome, whatsapp, senha_hotspot_encrypted, mikrotik_sync_status
        ) VALUES (?, ?, ?, ?, ?, ?, NULL, 'Legado Pendente', '11977771234', ?, 'pending')
    ");
    $stmt->execute([
        $estabId, $locId, mask_cpf(cpf_last4($legacyPendingCpf)), encrypt_value($legacyPendingCpf),
        cpf_last4($legacyPendingCpf), hash_cpf($legacyPendingCpf), encrypt_value('1234'),
    ]);
    $legacyPendingId = (int) $pdo->lastInsertId();

    $resPendLegacy = it_http('GET', "{$locUrl}/pending_users.php", ["X-Auth-Token: {$locToken}"]);
    $pendLegacy = json_decode($resPendLegacy['body'], true);
    it_assert(($pendLegacy['total'] ?? -1) === 1, 'pull inclui lead legado pending');
    it_assert(($pendLegacy['usuarios'][0]['username'] ?? '') === 'legado1234', 'lead legado pending recebe username novo');
    $stmt = $pdo->prepare('SELECT hotspot_username FROM leads WHERE id = ?');
    $stmt->execute([$legacyPendingId]);
    it_assert((string) $stmt->fetchColumn() === 'legado1234', 'username do legado pending é persistido');
    it_json('POST', "{$locUrl}/confirm_sync.php", ['usernames' => ['legado1234']], null, ["X-Auth-Token: {$locToken}"]);

    // -------------------------------------------------------------------------
    // 6. Redirecionamento pós-login: edição no superadmin, válido/vazio/inválido
    // -------------------------------------------------------------------------
    $resSuperLogin = it_json('POST', "{$locUrl}/superlogin.php", ['email' => $superEmail, 'password' => $superPass], $cookieSuper);
    it_assert($resSuperLogin['status'] === 200 && ($resSuperLogin['json']['status'] ?? '') === 'success', 'login superadmin de teste');

    $resEditPage = it_http('GET', "{$baseUrl}/superadmin/editar.php?id={$estabId}", [], null, $cookieSuper);
    it_assert($resEditPage['status'] === 200, 'página de edição do superadmin abre');
    $csrfSuper = '';
    if (preg_match("/const CSRF_TOKEN = '([a-f0-9]+)'/", $resEditPage['body'], $m)) {
        $csrfSuper = $m[1];
    }
    it_assert($csrfSuper !== '', 'CSRF do superadmin obtido');
    it_assert(strpos($resEditPage['body'], 'name="redirect_url"') !== false, 'formulário do superadmin tem campo redirect_url');

    $baseLocFields = [
        'id' => $locId,
        'nome' => 'Unidade S11',
        'tipo' => 'restaurante',
        'endereco' => '',
        'mikrotik_ip' => '',
        'mikrotik_port' => 443,
        'mikrotik_profile' => 'hotspot-guest',
        'mikrotik_api_user' => '',
    ];

    $resUpdValid = it_form("{$locUrl}/location_update.php", $baseLocFields + ['redirect_url' => 'https://promo.example.com/cardapio?loja=1'], $cookieSuper, ["X-CSRF-TOKEN: {$csrfSuper}"]);
    it_assert($resUpdValid['status'] === 200 && ($resUpdValid['json']['status'] ?? '') === 'success', 'location_update aceita redirect_url https');
    $stmt = $pdo->prepare('SELECT redirect_url FROM locations WHERE id = ?');
    $stmt->execute([$locId]);
    it_assert((string) $stmt->fetchColumn() === 'https://promo.example.com/cardapio?loja=1', 'redirect_url válida persistida');

    $resStatusRedir = it_http('GET', "{$locUrl}/sync_status.php?cpf_hash={$hashZero}", ["X-Auth-Token: {$locToken}"]);
    $statusRedir = json_decode($resStatusRedir['body'], true);
    it_assert(($statusRedir['redirect_url'] ?? null) === 'https://promo.example.com/cardapio?loja=1', 'sync_status devolve redirect_url atualizada');

    foreach (['javascript:alert(1)', 'data:text/html,<script>alert(1)</script>', 'ftp://exemplo.com/a', 'https://exemplo.com/a b'] as $badUrl) {
        $resBad = it_form("{$locUrl}/location_update.php", $baseLocFields + ['redirect_url' => $badUrl], $cookieSuper, ["X-CSRF-TOKEN: {$csrfSuper}"]);
        it_assert($resBad['status'] === 400, "location_update rejeita URL inválida: {$badUrl}");
        it_assert(stripos((string) ($resBad['json']['message'] ?? ''), 'inválida') !== false, "mensagem clara para URL inválida: {$badUrl}");
    }
    $stmt = $pdo->prepare('SELECT redirect_url FROM locations WHERE id = ?');
    $stmt->execute([$locId]);
    it_assert((string) $stmt->fetchColumn() === 'https://promo.example.com/cardapio?loja=1', 'URL inválida não altera redirect_url existente');

    $resUpdEmpty = it_form("{$locUrl}/location_update.php", $baseLocFields + ['redirect_url' => ''], $cookieSuper, ["X-CSRF-TOKEN: {$csrfSuper}"]);
    it_assert($resUpdEmpty['status'] === 200, 'location_update aceita redirect_url vazia');
    $stmt = $pdo->prepare('SELECT redirect_url FROM locations WHERE id = ?');
    $stmt->execute([$locId]);
    it_assert($stmt->fetchColumn() === null, 'redirect_url vazia vira NULL (libera direto)');
    $resStatusEmpty = it_http('GET', "{$locUrl}/sync_status.php?cpf_hash={$hashZero}", ["X-Auth-Token: {$locToken}"]);
    $statusEmpty = json_decode($resStatusEmpty['body'], true);
    it_assert(array_key_exists('redirect_url', $statusEmpty) && $statusEmpty['redirect_url'] === null, 'sync_status devolve redirect_url null quando vazia');

    // location_create valida URL
    $resCreateBad = it_form("{$locUrl}/location_create.php", [
        'estabelecimento_id' => $estabId,
        'nome' => 'Unidade Invalida',
        'redirect_url' => 'javascript:alert(1)',
    ], $cookieSuper, ["X-CSRF-TOKEN: {$csrfSuper}"]);
    it_assert($resCreateBad['status'] === 400, 'location_create rejeita URL inválida');
    $resCreateOk = it_form("{$locUrl}/location_create.php", [
        'estabelecimento_id' => $estabId,
        'nome' => 'Unidade Nova S11',
        'redirect_url' => 'https://ok.example.com/promo',
    ], $cookieSuper, ["X-CSRF-TOKEN: {$csrfSuper}"]);
    it_assert($resCreateOk['status'] === 200 && ($resCreateOk['json']['status'] ?? '') === 'success', 'location_create aceita URL válida');
    $createdLocId = (int) ($resCreateOk['json']['id'] ?? 0);
    if ($createdLocId > 0) {
        $stmt = $pdo->prepare('SELECT redirect_url FROM locations WHERE id = ?');
        $stmt->execute([$createdLocId]);
        it_assert((string) $stmt->fetchColumn() === 'https://ok.example.com/promo', 'redirect_url de nova unidade persistida');
    }

    // Restaura URL válida na unidade principal
    it_form("{$locUrl}/location_update.php", $baseLocFields + ['redirect_url' => 'https://example.com/promo'], $cookieSuper, ["X-CSRF-TOKEN: {$csrfSuper}"]);

    // -------------------------------------------------------------------------
    // 7. Excluir lead no painel (pending e synced) com auditoria sem CPF completo
    // -------------------------------------------------------------------------
    $resAdminLogin = it_json('POST', "{$locUrl}/login.php", ['email' => $estabEmail, 'password' => $estabPass], $cookieAdmin);
    it_assert($resAdminLogin['status'] === 200 && ($resAdminLogin['json']['status'] ?? '') === 'success', 'login admin do estabelecimento');

    $resAdminPage = it_http('GET', "{$baseUrl}/admin/index.php", [], null, $cookieAdmin);
    it_assert($resAdminPage['status'] === 200, 'painel admin abre');
    $csrfAdmin = '';
    if (preg_match("/const CSRF_TOKEN = '([a-f0-9]+)'/", $resAdminPage['body'], $m)) {
        $csrfAdmin = $m[1];
    }
    it_assert($csrfAdmin !== '', 'CSRF do painel admin obtido');
    it_assert(strpos($resAdminPage['body'], 'excluirLead') !== false && strpos($resAdminPage['body'], 'btn-delete-lead') !== false, 'painel admin contém ação de excluir com confirmação');

    $cpfDelete = it_cpf('123456789');
    $resSyncDel = it_json('POST', "{$locUrl}/sync.php", [
        'nome' => 'Apagar Teste',
        'cpf' => $cpfDelete,
        'whatsapp' => '11966665678',
        'data_nascimento' => $testBirth,
        'genero' => 'feminino',
        'consent' => true,
        'senha_hotspot' => '5678',
    ], null, ["X-Auth-Token: {$locToken}"]);
    it_assert($resSyncDel['status'] === 201, 'lead pending para exclusão criado');
    $deleteLeadId = (int) ($resSyncDel['json']['lead_id'] ?? 0);
    it_assert(($resSyncDel['json']['username'] ?? '') === 'apagar5678', 'username do lead de exclusão');

    // Sem CSRF -> 403 e lead permanece
    $resDelNoCsrf = it_json('POST', "{$locUrl}/lead_delete.php", ['id' => $deleteLeadId], $cookieAdmin);
    it_assert($resDelNoCsrf['status'] === 403, 'lead_delete exige CSRF');
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM leads WHERE id = ?');
    $stmt->execute([$deleteLeadId]);
    it_assert((int) $stmt->fetchColumn() === 1, 'lead permanece sem CSRF');

    // Exclusão correta
    $resDel = it_json('POST', "{$locUrl}/lead_delete.php", ['id' => $deleteLeadId], $cookieAdmin, ["X-CSRF-TOKEN: {$csrfAdmin}"]);
    it_assert($resDel['status'] === 200, 'lead_delete responde 200');
    it_assert(($resDel['json']['status'] ?? '') === 'success' && ($resDel['json']['deleted'] ?? 0) === 1, 'lead_delete exclui 1');
    it_assert(($resDel['json']['mikrotik_user_remains'] ?? true) === false, 'lead pending não deixa usuário no MikroTik');
    it_assert(stripos((string) ($resDel['json']['message'] ?? ''), 'fila') !== false, 'mensagem de pending removido da fila');

    $stmt->execute([$deleteLeadId]);
    it_assert((int) $stmt->fetchColumn() === 0, 'lead pending removido do banco');

    // Auditoria sem CPF completo
    $stmtAudit = $pdo->prepare("SELECT * FROM audit_logs WHERE estabelecimento_id = ? AND acao = 'lead_delete' ORDER BY id DESC LIMIT 1");
    $stmtAudit->execute([$estabId]);
    $audit = $stmtAudit->fetch();
    it_assert($audit !== false, 'exclusão gera audit_log lead_delete');
    $auditDetails = json_decode((string) ($audit['detalhes'] ?? ''), true);
    it_assert(($auditDetails['mikrotik_user_remains'] ?? null) === false, 'auditoria registra mikrotik_user_remains false');
    it_assert(($auditDetails['cpf_masked'] ?? '') === mask_cpf(cpf_last4($cpfDelete)), 'auditoria registra CPF mascarado');
    it_assert(($auditDetails['ator_email'] ?? '') === $estabEmail, 'auditoria registra quem excluiu');
    it_assert(strpos((string) ($audit['detalhes'] ?? ''), $cpfDelete) === false, 'auditoria não contém CPF completo');

    // Fila pull não contém mais o lead
    $resPendDel = it_http('GET', "{$locUrl}/pending_users.php", ["X-Auth-Token: {$locToken}"]);
    $pendDel = json_decode($resPendDel['body'], true);
    it_assert(($pendDel['total'] ?? -1) === 0, 'pending_users não devolve lead excluído');

    // Métrica do painel zera pendentes
    $resLeadsPanel = it_http('GET', "{$locUrl}/leads.php", [], null, $cookieAdmin);
    $leadsPanel = json_decode($resLeadsPanel['body'], true);
    it_assert(($leadsPanel['metricas']['pendentes'] ?? -1) === 0, 'painel mostra 0 pendentes após exclusão');

    // Outro estabelecimento não pode excluir lead alheio
    $cpfOther = it_cpf('987654321');
    $resSyncOther = it_json('POST', "{$locUrl}/sync.php", [
        'nome' => 'Outro Tenant',
        'cpf' => $cpfOther,
        'whatsapp' => '11944443333',
        'data_nascimento' => $testBirth,
        'genero' => 'outro',
        'consent' => true,
        'senha_hotspot' => '3333',
    ], null, ["X-Auth-Token: {$loc2Token}"]);
    $otherLeadId = (int) ($resSyncOther['json']['lead_id'] ?? 0);
    it_assert($otherLeadId > 0, 'lead de outro estabelecimento criado');
    $resDelCross = it_json('POST', "{$locUrl}/lead_delete.php", ['id' => $otherLeadId], $cookieAdmin, ["X-CSRF-TOKEN: {$csrfAdmin}"]);
    it_assert($resDelCross['status'] === 404, 'lead_delete não cruza estabelecimento');
    $stmtCount = $pdo->prepare('SELECT COUNT(*) FROM leads WHERE id = ?');
    $stmtCount->execute([$otherLeadId]);
    it_assert((int) $stmtCount->fetchColumn() === 1, 'lead de outro estabelecimento permanece');

    // Excluir lead synced -> flag e mensagem de usuário remanescente no MikroTik
    $resDelSynced = it_json('POST', "{$locUrl}/lead_delete.php", ['id' => $lead2Id], $cookieAdmin, ["X-CSRF-TOKEN: {$csrfAdmin}"]);
    it_assert($resDelSynced['status'] === 200 && ($resDelSynced['json']['mikrotik_user_remains'] ?? false) === true, 'lead synced informa usuário remanescente no MikroTik');
    it_assert(stripos((string) ($resDelSynced['json']['message'] ?? ''), 'MikroTik') !== false, 'mensagem de synced cita MikroTik');
    $stmtAudit->execute([$estabId]);
    $audit2 = $stmtAudit->fetch();
    $details2 = json_decode((string) ($audit2['detalhes'] ?? ''), true);
    it_assert(($details2['mikrotik_user_remains'] ?? null) === true, 'auditoria registra flag para lead synced');

    // -------------------------------------------------------------------------
    // 8. Ciclo Pull (manual via API): pending -> confirm -> vazio sem erro
    // -------------------------------------------------------------------------
    $resPendZero = it_http('GET', "{$locUrl}/pending_users.php", ["X-Auth-Token: {$locToken}"]);
    $pendZero = json_decode($resPendZero['body'], true);
    it_assert($resPendZero['status'] === 200 && ($pendZero['status'] ?? '') === 'success' && ($pendZero['total'] ?? -1) === 0, 'ciclo sem pendentes responde success');

    $cpfCycle = it_cpf('456789123');
    $resSyncCycle = it_json('POST', "{$locUrl}/sync.php", [
        'nome' => 'Ciclo Pull',
        'cpf' => $cpfCycle,
        'whatsapp' => '11933332222',
        'data_nascimento' => $testBirth,
        'genero' => 'masculino',
        'consent' => true,
        'senha_hotspot' => '2222',
    ], null, ["X-Auth-Token: {$locToken}"]);
    it_assert(($resSyncCycle['json']['username'] ?? '') === 'ciclo2222', 'username do ciclo pull');
    $resPullCycle = it_http('GET', "{$locUrl}/pending_users.php", ["X-Auth-Token: {$locToken}"]);
    $pullCycle = json_decode($resPullCycle['body'], true);
    it_assert(($pullCycle['total'] ?? -1) === 1 && ($pullCycle['usuarios'][0]['username'] ?? '') === 'ciclo2222', 'pull busca usuário pendente');
    $resConfCycle = it_json('POST', "{$locUrl}/confirm_sync.php", ['usernames' => ['ciclo2222']], null, ["X-Auth-Token: {$locToken}"]);
    it_assert(($resConfCycle['json']['updated'] ?? -1) === 1, 'pull confirma usuário');
    $resPendCycle2 = it_http('GET', "{$locUrl}/pending_users.php", ["X-Auth-Token: {$locToken}"]);
    $pendCycle2 = json_decode($resPendCycle2['body'], true);
    it_assert(($pendCycle2['total'] ?? -1) === 0, 'ciclo seguinte não reprocessa usuário confirmado');

    // Script RouterOS oficial continua com formato validado e placeholder
    $scriptRsc = file_get_contents(__DIR__ . '/../docs/mikrotik/mega-hotspot-sync.rsc');
    it_assert(is_string($scriptRsc) && strpos($scriptRsc, 'SUBSTITUIR_PELO_TOKEN_DA_UNIDADE') !== false, 'script RouterOS mantém placeholder de token');
    it_assert(strpos((string) $scriptRsc, 'keep-result') === false && strpos((string) $scriptRsc, 'mega-pending.json') === false, 'script RouterOS sem keep-result/arquivo temporário');
    it_assert(strpos((string) $scriptRsc, 'Confirmados ') !== false && strpos((string) $scriptRsc, ':log debug "MegaSync: Nenhum') !== false, 'script loga confirmação e não usa erro em fila vazia');

    // -------------------------------------------------------------------------
    // 9. Pacote ZIP contém script + instruções + portal atualizado
    // -------------------------------------------------------------------------
    $resZip = it_http('GET', "{$locUrl}/gerar_pacote.php?location_id={$locId}", [], null, $cookieSuper);
    it_assert($resZip['status'] === 200, 'gerar_pacote responde 200');
    it_assert(strpos($resZip['headers']['content-type'] ?? '', 'application/zip') !== false, 'gerar_pacote retorna ZIP');
    it_assert(substr($resZip['body'], 0, 2) === 'PK', 'corpo do pacote é ZIP válido');

    $zipPath = tempnam(sys_get_temp_dir(), 's11_pkg_');
    file_put_contents($zipPath, $resZip['body']);
    $zip = new ZipArchive();
    $opened = $zip->open($zipPath);
    it_assert($opened === true, 'ZIP do pacote abre');
    if ($opened === true) {
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        it_assert(in_array('hotspot/login.html', $names, true), 'pacote contém hotspot/login.html');
        it_assert(in_array('mikrotik/mega-hotspot-sync.rsc', $names, true), 'pacote contém mikrotik/mega-hotspot-sync.rsc');
        it_assert(in_array('LEIA-ME.txt', $names, true), 'pacote contém LEIA-ME.txt');
        $pkgScript = (string) $zip->getFromName('mikrotik/mega-hotspot-sync.rsc');
        it_assert(strpos($pkgScript, 'SUBSTITUIR_PELO_TOKEN_DA_UNIDADE') !== false, 'script do pacote tem placeholder de token');
        it_assert(strpos($pkgScript, $locToken) === false, 'script do pacote não contém token real');
        $pkgReadme = (string) $zip->getFromName('LEIA-ME.txt');
        it_assert(strpos($pkgReadme, 'flash/hotspot') !== false, 'LEIA-ME cita flash/hotspot');
        it_assert(strpos($pkgReadme, 'read, write, test') !== false, 'LEIA-ME cita policy read,write,test');
        $pkgLogin = (string) $zip->getFromName('hotspot/login.html');
        it_assert(strpos($pkgLogin, 'urlRedirecionamentoValida') !== false, 'login.html do pacote contém redirecionamento validado');
        it_assert(strpos($pkgLogin, $locToken) !== false, 'login.html do pacote recebe token da unidade');
        $zip->close();
    }
    @unlink($zipPath);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage() . "\n");
    $failed++;
} finally {
    @unlink($cookieAdmin);
    @unlink($cookieSuper);
}

echo "Sprint 11 integration tests: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
