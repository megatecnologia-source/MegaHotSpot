<?php
/**
 * tests/sprint11_cors_deploy_test.php
 * Regressão do hotfix de CORS do portal (Sprint 11).
 *
 * Reproduz o cenário de produção que falhou:
 *   - ALLOWED_ORIGINS contém apenas as origens oficiais (painel/site), SEM IP privado;
 *   - o navegador do cliente abre o portal no gateway MikroTik (http://172.16.0.1,
 *     http://192.168.88.1, http://10.0.0.1) e faz preflight OPTIONS nos endpoints
 *     públicos (sync.php, sync_status.php, visit.php, mac_check.php);
 *   - a resposta precisa refletir a origem do gateway em Access-Control-Allow-Origin.
 *
 * Roda sem banco de dados (o preflight responde 204 antes de qualquer query), usando
 * o servidor embutido do PHP com um arquivo de ambiente isolado.
 *
 * Uso:
 *   php tests/sprint11_cors_deploy_test.php
 *   TEST_DOCROOT=/caminho/de/outro/checkout php tests/sprint11_cors_deploy_test.php
 *
 * O teste FALHA em qualquer checkout anterior ao hotfix (ex.: Sprint 10), que é
 * exatamente o comportamento observado em produção.
 */

declare(strict_types=1);

$docroot = rtrim((string) (getenv('TEST_DOCROOT') ?: dirname(__DIR__)), '/');
if (!is_file($docroot . '/api/v1/sync.php') || !is_file($docroot . '/config/app.php')) {
    fwrite(STDERR, "Docroot inválido (sem api/v1/sync.php ou config/app.php): {$docroot}\n");
    exit(2);
}

$passed = 0;
$failed = 0;

function cors_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

/**
 * HTTP via wrapper de stream (não exige ext-curl, disponível em qualquer PHP).
 *
 * @return array{status:int,headers:array<string,string>,body:string,error:string}
 */
function cors_http(string $method, string $url, array $headers = []): array
{
    $context = stream_context_create([
        'http' => [
            'method'           => $method,
            'header'           => implode("\r\n", array_merge(['Connection: close'], $headers)),
            'ignore_errors'    => true,
            'follow_location'  => 0,
            'max_redirects'    => 0,
            'timeout'          => 10,
            'protocol_version' => 1.1,
        ],
    ]);

    $body       = @file_get_contents($url, false, $context);
    $rawHeaders = $http_response_header ?? [];
    $status     = 0;
    $respHeaders = [];

    foreach ($rawHeaders as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status = (int) $m[1];
            $respHeaders = []; // cada bloco de resposta recomeça os headers
            continue;
        }
        if (strpos($line, ':') !== false) {
            [$name, $value] = explode(':', $line, 2);
            $respHeaders[strtolower(trim($name))] = trim($value);
        }
    }

    return [
        'status'  => $status,
        'headers' => $respHeaders,
        'body'    => is_string($body) ? $body : '',
        'error'   => $body === false ? 'falha de conexão HTTP' : '',
    ];
}

function cors_free_port(): int
{
    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($sock === false) {
        throw new RuntimeException("Não foi possível reservar porta local: {$errstr}");
    }
    $name = (string) stream_socket_get_name($sock, false);
    fclose($sock);
    return (int) substr($name, (int) strrpos($name, ':') + 1);
}

// -----------------------------------------------------------------------------
// 1. Garantia estática: os endpoints públicos do portal usam o CORS público
// -----------------------------------------------------------------------------
$endpoints = [
    'sync.php'        => 'POST',
    'sync_status.php' => 'GET',
    'visit.php'       => 'POST',
    'mac_check.php'   => 'POST',
];

foreach ($endpoints as $file => $method) {
    $path = $docroot . '/api/v1/' . $file;
    $src  = (string) @file_get_contents($path);
    cors_assert($src !== '', "lê api/v1/{$file}");
    cors_assert(
        strpos($src, 'apply_portal_cors_headers(') !== false,
        "api/v1/{$file} usa apply_portal_cors_headers()"
    );
    cors_assert(
        strpos($src, 'apply_cors_headers(') === false,
        "api/v1/{$file} não usa o CORS estrito (apply_cors_headers)"
    );
}

$appSrc = (string) @file_get_contents($docroot . '/config/app.php');
cors_assert(strpos($appSrc, 'function is_private_gateway_origin(') !== false, 'config/app.php define is_private_gateway_origin()');
cors_assert(strpos($appSrc, 'function apply_portal_cors_headers(') !== false, 'config/app.php define apply_portal_cors_headers()');

// -----------------------------------------------------------------------------
// 2. Health expõe o build implantado (detecta deploy parado na branch errada)
// -----------------------------------------------------------------------------
$healthSrc = (string) @file_get_contents($docroot . '/api/v1/health.php');
cors_assert(strpos($healthSrc, "'build'") !== false, 'health.php publica o campo build');
cors_assert(strpos($healthSrc, 'config/app.php') !== false, 'health.php calcula o build a partir de config/app.php');

// -----------------------------------------------------------------------------
// 3. Servidor embutido com ALLOWED_ORIGINS de produção (sem IP privado)
// -----------------------------------------------------------------------------
$tmpDir = sys_get_temp_dir() . '/megahotspot-cors-' . bin2hex(random_bytes(4));
if (!mkdir($tmpDir, 0700, true) && !is_dir($tmpDir)) {
    fwrite(STDERR, "Não foi possível criar diretório temporário: {$tmpDir}\n");
    exit(2);
}

$envFile = $tmpDir . '/.megahotspot.env';
file_put_contents(
    $envFile,
    "ALLOWED_ORIGINS=https://painel.megatecnologias.com,https://megatecnologias.com\n"
);

$serverLog = $tmpDir . '/server.log';
$port      = cors_free_port();
$baseUrl   = "http://127.0.0.1:{$port}";

$serverEnv = [
    'PATH'                 => getenv('PATH') ?: '/usr/bin:/bin',
    'HOME'                 => $tmpDir,
    'ALLOWED_ORIGINS'      => 'https://painel.megatecnologias.com,https://megatecnologias.com',
    'MEGAHOTSPOT_ENV_FILE' => $envFile,
    'APP_ENCRYPTION_KEY'   => base64_encode(str_repeat('k', 32)),
];

$descriptors = [
    0 => ['file', '/dev/null', 'r'],
    1 => ['file', $serverLog, 'a'],
    2 => ['file', $serverLog, 'a'],
];

$proc = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $docroot],
    $descriptors,
    $pipes,
    $docroot,
    $serverEnv
);

if (!is_resource($proc)) {
    fwrite(STDERR, "Não foi possível iniciar o servidor PHP embutido.\n");
    exit(2);
}

$cleanup = static function () use ($proc, $tmpDir): void {
    if (is_resource($proc)) {
        @proc_terminate($proc);
        @proc_close($proc);
    }
    foreach (glob($tmpDir . '/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($tmpDir);
};
register_shutdown_function($cleanup);

// Espera o servidor responder (máximo ~5s)
$ready = false;
for ($i = 0; $i < 50; $i++) {
    $probe = cors_http('GET', "{$baseUrl}/api/v1/sync.php");
    if ($probe['status'] > 0) {
        $ready = true;
        break;
    }
    usleep(100000);
}

if (!$ready) {
    fwrite(STDERR, "Servidor embutido não respondeu. Log:\n" . (string) @file_get_contents($serverLog) . "\n");
    exit(2);
}

/**
 * Executa o preflight e devolve os headers normalizados.
 *
 * @return array{status:int,headers:array<string,string>}
 */
function cors_preflight(string $baseUrl, string $file, string $method, string $origin): array
{
    return cors_http('OPTIONS', "{$baseUrl}/api/v1/{$file}", [
        'Origin: ' . $origin,
        'Access-Control-Request-Method: ' . $method,
        'Access-Control-Request-Headers: content-type,x-auth-token',
    ]);
}

// 3.1 Origens reais de gateway MikroTik precisam ser refletidas
$privateOrigins = [
    'http://172.16.0.1',
    'http://192.168.88.1',
    'http://10.0.0.1',
    'http://10.20.30.40:8080',
];

foreach ($endpoints as $file => $method) {
    foreach ($privateOrigins as $origin) {
        $res = cors_preflight($baseUrl, $file, $method, $origin);
        $label = "{$file} [{$origin}]";

        cors_assert($res['status'] === 204, "preflight {$label} responde 204 (veio {$res['status']})");
        cors_assert(
            ($res['headers']['access-control-allow-origin'] ?? '') === $origin,
            "preflight {$label} reflete Access-Control-Allow-Origin"
        );
        cors_assert(
            stripos($res['headers']['vary'] ?? '', 'origin') !== false,
            "preflight {$label} envia Vary: Origin"
        );
        cors_assert(
            ($res['headers']['access-control-allow-origin'] ?? '') !== '*',
            "preflight {$label} não usa wildcard"
        );
        cors_assert(
            !isset($res['headers']['access-control-allow-credentials']),
            "preflight {$label} não habilita credenciais"
        );
        cors_assert(
            stripos($res['headers']['access-control-allow-methods'] ?? '', $method) !== false,
            "preflight {$label} libera o método {$method}"
        );
        cors_assert(
            stripos($res['headers']['access-control-allow-headers'] ?? '', 'content-type') !== false,
            "preflight {$label} libera Content-Type"
        );
    }
}

// 3.2 Origem oficial continua funcionando
$panelOrigin = 'https://painel.megatecnologias.com';
$res = cors_preflight($baseUrl, 'sync.php', 'POST', $panelOrigin);
cors_assert(
    ($res['headers']['access-control-allow-origin'] ?? '') === $panelOrigin,
    'preflight sync.php mantém a origem oficial do painel'
);

// 3.3 Origens não autorizadas não podem receber ACAO
$deniedOrigins = [
    'https://site-qualquer.example',
    'http://172.16.0.1.evil.example',
    'http://172.15.0.1',
    'https://172.16.0.1',
    'http://8.8.8.8',
];

foreach ($deniedOrigins as $origin) {
    $res = cors_preflight($baseUrl, 'sync.php', 'POST', $origin);
    cors_assert(
        !isset($res['headers']['access-control-allow-origin']),
        "preflight sync.php nega origem não autorizada [{$origin}]"
    );
    cors_assert($res['status'] === 204, "preflight sync.php responde 204 mesmo negando [{$origin}]");
}

// 3.4 Sem Origin (cURL do MikroTik) não recebe ACAO
$res = cors_http('OPTIONS', "{$baseUrl}/api/v1/sync.php", [
    'Access-Control-Request-Method: POST',
]);
cors_assert($res['status'] === 204, 'preflight sem Origin responde 204');
cors_assert(!isset($res['headers']['access-control-allow-origin']), 'preflight sem Origin não inventa ACAO');

// -----------------------------------------------------------------------------
// Resultado
// -----------------------------------------------------------------------------
echo "sprint11_cors_deploy_test: {$passed} passed, {$failed} failed (docroot: {$docroot})\n";

if ($failed > 0) {
    fwrite(STDERR, "Log do servidor embutido:\n" . (string) @file_get_contents($serverLog) . "\n");
    exit(1);
}

exit(0);
