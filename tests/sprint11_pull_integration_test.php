<?php
/**
 * tests/sprint11_pull_integration_test.php
 * Regressão do hotfix de pull/localização (Sprint 11) contra PHP + MySQL reais.
 *
 * Executar com o servidor da aplicação no ar (o mesmo checkout e as mesmas
 * variáveis DB_HOST, DB_NAME, DB_USER, DB_PASS, APP_ENCRYPTION_KEY do servidor)
 * e migrations aplicadas:
 *
 *   TEST_BASE_URL=http://127.0.0.1:8080 php tests/sprint11_pull_integration_test.php
 *
 * Cenários que reproduzem produção:
 *   1. token legado do estabelecimento com UMA unidade ativa cria o lead NA unidade;
 *   2. pull do MikroTik (pending_users) devolve o lead mesmo com token legado;
 *   3. lead antigo com location_id NULL é adotado pela unidade no pull (sem 500);
 *   4. username legado colidente é corrigido, não derruba o pull;
 *   5. senha criptografada corrompida é ignorada sem 500;
 *   6. estabelecimento com 2+ unidades mantém o fallback NULL (use o token da unidade);
 *   7. erro interno (nome acima do limite da coluna) responde 500 genérico E fica
 *      registrado em logs/app.log;
 *   8. ciclo completo com CPF começando por zero: sync -> pull -> confirm -> synced.
 *
 * O script cria dados próprios (tokens UUID aleatórios) e não apaga dados existentes.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/crypto.php';
require_once __DIR__ . '/../config/db.php';

$baseUrl = rtrim((string) (getenv('TEST_BASE_URL') ?: 'http://127.0.0.1:8080'), '/');
$passed  = 0;
$failed  = 0;

function pi_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

function pi_cpf(string $base9): string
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
function pi_http(string $method, string $url, array $headers = [], ?string $body = null): array
{
    $ch = curl_init($url);
    $respHeaders = [];

    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$respHeaders): int {
            $trimmed = trim($line);
            if ($trimmed !== '' && strpos($trimmed, ':') !== false) {
                [$name, $value] = explode(':', $trimmed, 2);
                $respHeaders[strtolower(trim($name))] = trim($value);
            }
            return strlen($line);
        },
    ]);

    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }

    $respBody = curl_exec($ch);
    $status   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err      = curl_error($ch);
    curl_close($ch);

    if ($respBody === false) {
        throw new RuntimeException("cURL falhou ({$method} {$url}): {$err}");
    }

    return ['status' => $status, 'headers' => $respHeaders, 'body' => (string) $respBody];
}

function pi_json(string $method, string $url, array $payload, array $extraHeaders = []): array
{
    $res = pi_http(
        $method,
        $url,
        array_merge(['Content-Type: application/json'], $extraHeaders),
        json_encode($payload)
    );
    $decoded = json_decode($res['body'], true);
    $res['json'] = is_array($decoded) ? $decoded : null;
    return $res;
}

$pdo = DB::getInstance();

$hasUsername = (bool) $pdo->query("SHOW COLUMNS FROM leads LIKE 'hotspot_username'")->fetch();
$hasRedirect = (bool) $pdo->query("SHOW COLUMNS FROM locations LIKE 'redirect_url'")->fetch();
if (!$hasUsername || !$hasRedirect) {
    fwrite(STDERR, "Migrations da Sprint 11 não aplicadas (hotspot_username/redirect_url ausentes).\n");
    exit(2);
}

$suffix     = bin2hex(random_bytes(4));
$apiUrl     = "{$baseUrl}/api/v1";
$estabToken = uuid4();
$locToken   = uuid4();
$birth      = (new DateTimeImmutable('-25 years'))->format('Y-m-d');

// Estabelecimento A: exatamente uma unidade ativa (cenário do bug de produção).
$stmt = $pdo->prepare("
    INSERT INTO estabelecimentos (cliente_token, nome, email_login, password_hash, ativo)
    VALUES (?, ?, ?, ?, 1)
");
$stmt->execute([$estabToken, "Pull A {$suffix}", "pull-a-{$suffix}@example.test", password_hash('x', PASSWORD_DEFAULT)]);
$estabA = (int) $pdo->lastInsertId();

$stmt = $pdo->prepare("
    INSERT INTO locations (estabelecimento_id, cliente_token, nome, tipo, mikrotik_profile, ativo)
    VALUES (?, ?, ?, 'restaurante', 'hotspot-guest', 1)
");
$stmt->execute([$estabA, $locToken, "Unidade A {$suffix}"]);
$locA = (int) $pdo->lastInsertId();

// Estabelecimento B: duas unidades ativas (fallback ambíguo).
$stmt = $pdo->prepare("
    INSERT INTO estabelecimentos (cliente_token, nome, email_login, password_hash, ativo)
    VALUES (?, ?, ?, ?, 1)
");
$stmt->execute([uuid4(), "Pull B {$suffix}", "pull-b-{$suffix}@example.test", password_hash('x', PASSWORD_DEFAULT)]);
$estabB = (int) $pdo->lastInsertId();
$estabBToken = (string) $pdo->query('SELECT cliente_token FROM estabelecimentos WHERE id = ' . $estabB)->fetchColumn();

$stmt = $pdo->prepare("
    INSERT INTO locations (estabelecimento_id, cliente_token, nome, tipo, mikrotik_profile, ativo)
    VALUES (?, ?, ?, 'restaurante', 'hotspot-guest', 1)
");
$stmt->execute([$estabB, uuid4(), "Unidade B1 {$suffix}"]);
$locB1 = (int) $pdo->lastInsertId();
$stmt->execute([$estabB, uuid4(), "Unidade B2 {$suffix}"]);
$locB2 = (int) $pdo->lastInsertId();

$leadByCpf = static function (int $estabId, string $cpf) use ($pdo): array {
    $stmt = $pdo->prepare('SELECT * FROM leads WHERE estabelecimento_id = ? AND cpf_hash = ? LIMIT 1');
    $stmt->execute([$estabId, hash_cpf($cpf)]);
    return $stmt->fetch() ?: [];
};

$leadById = static function (int $leadId) use ($pdo): array {
    $stmt = $pdo->prepare('SELECT * FROM leads WHERE id = ?');
    $stmt->execute([$leadId]);
    return $stmt->fetch() ?: [];
};

// -----------------------------------------------------------------------------
// 1. Contexto do token legado com uma unidade ativa
// -----------------------------------------------------------------------------
$ctxFallback = resolve_token_context($pdo, $estabToken);
pi_assert($ctxFallback !== null, 'token do estabelecimento resolve contexto');
pi_assert((int) ($ctxFallback['location_id'] ?? 0) === $locA, 'fallback do estabelecimento usa a única unidade ativa');

$ctxMulti = resolve_token_context($pdo, $estabBToken);
pi_assert($ctxMulti !== null && $ctxMulti['location_id'] === null, 'com 2+ unidades ativas o fallback fica NULL');

// -----------------------------------------------------------------------------
// 2. Cadastro com CPF começando por zero usando token legado do estabelecimento
// -----------------------------------------------------------------------------
$cpfZero = pi_cpf('012345678');
pi_assert(strlen($cpfZero) === 11 && $cpfZero[0] === '0', 'CPF de teste começa com zero');

$resSync = pi_json('POST', "{$apiUrl}/sync.php", [
    'nome'              => 'Emanuel Zero',
    'cpf'               => $cpfZero,
    'whatsapp'          => '11987654737',
    'data_nascimento'   => $birth,
    'genero'            => 'masculino',
    'consent'           => true,
    'senha_hotspot'     => '4737',
], ["X-Auth-Token: {$estabToken}"]);
pi_assert($resSync['status'] === 201, 'sync com token do estabelecimento responde 201 (recebido ' . $resSync['status'] . ')');

$leadZero = $leadByCpf($estabA, $cpfZero);
pi_assert(!empty($leadZero), 'lead do CPF zero foi criado');
pi_assert((int) ($leadZero['location_id'] ?? 0) === $locA, 'lead nasce na unidade do contexto (não em NULL/Padrão)');
pi_assert(($leadZero['hotspot_username'] ?? '') === 'emanuel4737', 'username nome+4 dígitos persistido');
pi_assert((string) ($resSync['json']['username'] ?? '') === 'emanuel4737', 'sync devolve username como string');

// -----------------------------------------------------------------------------
// 3. Pull do MikroTik encontra o lead (token do estabelecimento)
// -----------------------------------------------------------------------------
$resPull = pi_http('GET', "{$apiUrl}/pending_users.php", ["X-Auth-Token: {$estabToken}"]);
$pull = json_decode($resPull['body'], true);
pi_assert($resPull['status'] === 200, 'pending_users responde 200 com token do estabelecimento');
pi_assert(($pull['total'] ?? -1) === 1, 'pull devolve exatamente 1 pendente');
pi_assert(($pull['usuarios'][0]['username'] ?? '') === 'emanuel4737', 'pull devolve username do lead');
pi_assert(($pull['usuarios'][0]['password'] ?? '') === '4737', 'pull devolve senha de 4 dígitos');

// -----------------------------------------------------------------------------
// 4. Lead legado com location_id NULL é adotado pela unidade (sem 500)
// -----------------------------------------------------------------------------
$legacyCpf = pi_cpf('123123123');
$stmt = $pdo->prepare("
    INSERT INTO leads (
        estabelecimento_id, location_id, cpf, cpf_encrypted, cpf_last4, cpf_hash,
        hotspot_username, nome, whatsapp, senha_hotspot_encrypted, mikrotik_sync_status
    ) VALUES (?, NULL, ?, ?, ?, ?, NULL, 'Emanuel Legado', '11987654737', ?, 'pending')
");
$stmt->execute([
    $estabA,
    mask_cpf(cpf_last4($legacyCpf)),
    encrypt_value($legacyCpf),
    cpf_last4($legacyCpf),
    hash_cpf($legacyCpf),
    encrypt_value('4737'),
]);
$legacyId = (int) $pdo->lastInsertId();

// Lead com senha criptografada corrompida: não pode derrubar o pull.
$brokenCpf = pi_cpf('456456456');
$stmt = $pdo->prepare("
    INSERT INTO leads (
        estabelecimento_id, location_id, cpf, cpf_encrypted, cpf_last4, cpf_hash,
        hotspot_username, nome, whatsapp, senha_hotspot_encrypted, mikrotik_sync_status
    ) VALUES (?, NULL, ?, ?, ?, ?, NULL, 'Senha Quebrada', '11955551234', 'lixo-nao-criptografado', 'pending')
");
$stmt->execute([
    $estabA,
    mask_cpf(cpf_last4($brokenCpf)),
    encrypt_value($brokenCpf),
    cpf_last4($brokenCpf),
    hash_cpf($brokenCpf),
]);
$brokenId = (int) $pdo->lastInsertId();

$resPullUnit = pi_http('GET', "{$apiUrl}/pending_users.php", ["X-Auth-Token: {$locToken}"]);
$pullUnit = json_decode($resPullUnit['body'], true);
pi_assert($resPullUnit['status'] === 200, 'pull da unidade responde 200 mesmo com lead legado/corrompido');
pi_assert(($pullUnit['total'] ?? -1) === 2, 'pull da unidade devolve o lead novo e o legado (senha quebrada é ignorada)');

$legacy = $leadById($legacyId);
pi_assert((int) ($legacy['location_id'] ?? 0) === $locA, 'lead legado NULL é adotado pela unidade no pull');
pi_assert((string) ($legacy['hotspot_username'] ?? '') === 'emanuel47372', 'username do lead legado é único na unidade');

$broken = $leadById($brokenId);
pi_assert((string) ($broken['hotspot_username'] ?? '') === '', 'lead com senha corrompida não recebe username');

// -----------------------------------------------------------------------------
// 5. Username legado colidente no destino não vira 500
// -----------------------------------------------------------------------------
$collideCpf = pi_cpf('789789789');
$stmt = $pdo->prepare("
    INSERT INTO leads (
        estabelecimento_id, location_id, cpf, cpf_encrypted, cpf_last4, cpf_hash,
        hotspot_username, nome, whatsapp, senha_hotspot_encrypted, mikrotik_sync_status
    ) VALUES (?, NULL, ?, ?, ?, ?, 'emanuel4737', 'Emanuel Colidente', '11987654737', ?, 'pending')
");
$stmt->execute([
    $estabA,
    mask_cpf(cpf_last4($collideCpf)),
    encrypt_value($collideCpf),
    cpf_last4($collideCpf),
    hash_cpf($collideCpf),
    encrypt_value('4737'),
]);
$collideId = (int) $pdo->lastInsertId();

$resPullCollide = pi_http('GET', "{$apiUrl}/pending_users.php", ["X-Auth-Token: {$locToken}"]);
$pullCollide = json_decode($resPullCollide['body'], true);
pi_assert($resPullCollide['status'] === 200, 'pull não retorna 500 quando o username legado colide');
$collide = $leadById($collideId);
pi_assert((int) ($collide['location_id'] ?? 0) === $locA, 'lead colidente é adotado pela unidade');
pi_assert((string) ($collide['hotspot_username'] ?? '') !== 'emanuel4737', 'username colidente é regenerado');

// Usernames devolvidos no lote são únicos (o roteador não sobrescreve senha de outro)
$usernames = array_map(static fn(array $u): string => strtolower((string) $u['username']), $pullCollide['usuarios'] ?? []);
pi_assert(count($usernames) === count(array_unique($usernames)), 'pull não devolve username duplicado no mesmo lote');

// -----------------------------------------------------------------------------
// 6. Migration 015: backfill de leads pendentes sem unidade
// -----------------------------------------------------------------------------
$backfillCpf = pi_cpf('321321321');
$stmt = $pdo->prepare("
    INSERT INTO leads (
        estabelecimento_id, location_id, cpf, cpf_encrypted, cpf_last4, cpf_hash,
        hotspot_username, nome, whatsapp, senha_hotspot_encrypted, mikrotik_sync_status
    ) VALUES (?, NULL, ?, ?, ?, ?, 'backfill1234', 'Backfill Teste', '11944441234', ?, 'pending')
");
$stmt->execute([
    $estabA,
    mask_cpf(cpf_last4($backfillCpf)),
    encrypt_value($backfillCpf),
    cpf_last4($backfillCpf),
    hash_cpf($backfillCpf),
    encrypt_value('1234'),
]);
$backfillId = (int) $pdo->lastInsertId();

// Lead do estabelecimento com 2+ unidades ativas: NÃO pode ser movido pela migration.
$multiCpf = pi_cpf('654654654');
$stmtMulti = $pdo->prepare("
    INSERT INTO leads (
        estabelecimento_id, location_id, cpf, cpf_encrypted, cpf_last4, cpf_hash,
        hotspot_username, nome, whatsapp, senha_hotspot_encrypted, mikrotik_sync_status
    ) VALUES (?, NULL, ?, ?, ?, ?, NULL, 'Multi Unidade', '11933331234', ?, 'pending')
");
$stmtMulti->execute([
    $estabB,
    mask_cpf(cpf_last4($multiCpf)),
    encrypt_value($multiCpf),
    cpf_last4($multiCpf),
    hash_cpf($multiCpf),
    encrypt_value('1234'),
]);
$multiId = (int) $pdo->lastInsertId();

$migrationSql = (string) file_get_contents(__DIR__ . '/../sql/migrations/015_backfill_pending_lead_location.sql');
$migrationLines = preg_split('/\R/', $migrationSql) ?: [];
$migrationSql = implode("\n", array_filter(
    $migrationLines,
    static fn(string $line): bool => strpos(ltrim($line), '--') !== 0
));
foreach (explode(';', $migrationSql) as $statement) {
    $statement = trim($statement);
    if ($statement !== '') {
        $pdo->exec($statement);
    }
}

$backfilled = $leadById($backfillId);
pi_assert((int) ($backfilled['location_id'] ?? 0) === $locA, 'migration 015 vincula lead pendente à única unidade');
pi_assert($backfilled['hotspot_username'] === null, 'migration 015 limpa username pendente para regenerar no escopo');

$multi = $leadById($multiId);
pi_assert($multi['location_id'] === null, 'migration não inventa unidade quando há 2+ unidades ativas');

// -----------------------------------------------------------------------------
// 7. Erro interno é 500 genérico E registrado no log do servidor
// -----------------------------------------------------------------------------
$logPath = dirname(__DIR__) . '/logs/app.log';
$logBefore = is_file($logPath) ? (string) file_get_contents($logPath) : null;

$resTooLong = pi_json('POST', "{$apiUrl}/sync.php", [
    'nome'              => str_repeat('A', 300),
    'cpf'               => pi_cpf('159159159'),
    'whatsapp'          => '11987650000',
    'data_nascimento'   => $birth,
    'genero'            => 'masculino',
    'consent'           => true,
    'senha_hotspot'     => '0000',
], ["X-Auth-Token: {$locToken}"]);
pi_assert($resTooLong['status'] === 500, 'erro interno responde 500 (recebido ' . $resTooLong['status'] . ')');
pi_assert(stripos($resTooLong['body'], 'SQLSTATE') === false && stripos($resTooLong['body'], 'Data too long') === false, 'resposta 500 não expõe detalhe interno');

if ($logBefore !== null || is_file($logPath)) {
    clearstatcache(true, $logPath);
    $logNow = is_file($logPath) ? (string) file_get_contents($logPath) : '';
    if ($logNow === '' && $logBefore !== null) {
        $logNow = $logBefore;
    }
    pi_assert(strpos($logNow, 'sync:') !== false, 'erro interno do sync fica registrado em logs/app.log');
}

// -----------------------------------------------------------------------------
// 8. Ciclo completo: pull -> confirm -> synced (sem loop)
// -----------------------------------------------------------------------------
$resPullFinal = pi_http('GET', "{$apiUrl}/pending_users.php", ["X-Auth-Token: {$locToken}"]);
$pullFinal = json_decode($resPullFinal['body'], true);
$toConfirm = array_values(array_map(
    static fn(array $u): string => (string) $u['username'],
    $pullFinal['usuarios'] ?? []
));
pi_assert(count($toConfirm) > 0, 'pull final devolve usuários para confirmar');

$resConfirm = pi_json('POST', "{$apiUrl}/confirm_sync.php", ['usernames' => $toConfirm], ["X-Auth-Token: {$locToken}"]);
pi_assert($resConfirm['status'] === 200, 'confirm_sync responde 200');
pi_assert((int) ($resConfirm['json']['updated'] ?? 0) === count($toConfirm), 'confirm_sync marca todos como synced');

$resPullEmpty = pi_http('GET', "{$apiUrl}/pending_users.php", ["X-Auth-Token: {$locToken}"]);
$pullEmpty = json_decode($resPullEmpty['body'], true);
pi_assert(($pullEmpty['total'] ?? -1) === 0, 'fila zera após confirmação (sem loop de pending)');

// Restaura o log para não deixar lixo de teste quando o arquivo já existia.
if (is_file($logPath)) {
    if ($logBefore === null) {
        @unlink($logPath);
    } else {
        @file_put_contents($logPath, $logBefore);
    }
}

// -----------------------------------------------------------------------------
// Resultado
// -----------------------------------------------------------------------------
echo "sprint11_pull_integration_test: {$passed} passed, {$failed} failed\n";

exit($failed > 0 ? 1 : 0);
