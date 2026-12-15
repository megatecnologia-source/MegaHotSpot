<?php
/**
 * scripts/deploy_runner.php
 * Motor do deploy automático (Sprint 10).
 *
 * Executado SOMENTE via CLI (cron da Hostinger, a cada 1 minuto):
 *   php scripts/deploy_runner.php
 *
 * Fluxo:
 *   lock → detecta mudança (hash de sql/migrations + sql/schema.sql + VERSION)
 *   → valida ambiente → backup se houver migration pendente em banco com dados
 *   → migrations → seed do superadmin (só se não existir nenhum)
 *   → opcache_reset → health interno → grava estado e log.
 *
 * Nunca é executável pelo navegador; nunca registra valores de segredos.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('403 Forbidden');
}

require_once __DIR__ . '/../config/env.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/migrate.php';

const DEPLOY_REQUIRED_ENV = [
    'DB_HOST',
    'DB_NAME',
    'DB_USER',
    'DB_PASS',
    'APP_ENCRYPTION_KEY',
    'APP_ENV',
    'ALLOWED_ORIGINS',
    'PAINEL_BASE_URL',
    'API_BASE_URL',
    'SUPERADMIN_EMAIL',
    'SUPERADMIN_PASSWORD',
    'CRON_TOKEN',
];

const DEPLOY_REQUIRED_TABLES = [
    'superadmins',
    'estabelecimentos',
    'locations',
    'leads',
    'visits',
    'consents',
    'audit_logs',
    'usuarios_admin',
];

const DEPLOY_LOG_MAX_BYTES = 1048576; // ~1 MB
const DEPLOY_BACKUPS_TO_KEEP = 10;

/**
 * Logger em arquivo: uma linha por evento, sem segredos.
 * Rotaciona (renomeia para .1) quando passa de ~1 MB.
 */
function deploy_logger(string $logPath): callable
{
    return static function (string $message) use ($logPath): void {
        if (is_file($logPath) && @filesize($logPath) > DEPLOY_LOG_MAX_BYTES) {
            @rename($logPath, $logPath . '.1');
        }
        $line = '[' . gmdate('Y-m-d H:i:s') . ' UTC] ' . $message . "\n";
        @file_put_contents($logPath, $line, FILE_APPEND | LOCK_EX);
    };
}

function deploy_read_state(string $statePath): array
{
    if (!is_file($statePath)) {
        return [];
    }
    $raw = @file_get_contents($statePath);
    if ($raw === false) {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function deploy_write_state(string $statePath, array $state): void
{
    $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    @file_put_contents($statePath, ($json ?: '{}') . "\n", LOCK_EX);
}

/**
 * Hash SHA-256 do conteúdo de sql/migrations/*.sql + sql/schema.sql + VERSION.
 */
function deploy_compute_hash(string $appDir): string
{
    $parts = [];
    $migDir = $appDir . '/sql/migrations';
    $files  = glob($migDir . '/*.sql') ?: [];
    sort($files, SORT_STRING);

    foreach ($files as $file) {
        $parts[] = 'migrations/' . basename($file) . ':' . hash_file('sha256', $file);
    }

    $schema = $appDir . '/sql/schema.sql';
    if (is_file($schema)) {
        $parts[] = 'schema.sql:' . hash_file('sha256', $schema);
    }

    $version = $appDir . '/VERSION';
    if (is_file($version)) {
        $parts[] = 'VERSION:' . hash_file('sha256', $version);
    }

    return hash('sha256', implode("\n", $parts));
}

/**
 * @return string[] nomes das chaves obrigatórias ausentes (nunca valores)
 */
function deploy_validate_env(): array
{
    $missing = [];
    foreach (DEPLOY_REQUIRED_ENV as $key) {
        $value = getenv($key);
        if ($value === false || trim((string) $value) === '') {
            $missing[] = $key;
        }
    }
    return $missing;
}

function deploy_command_exists(string $command): bool
{
    if (!function_exists('shell_exec')) {
        return false;
    }
    $path = @shell_exec('command -v ' . escapeshellarg($command) . ' 2>/dev/null');
    return is_string($path) && trim($path) !== '';
}

function deploy_has_user_tables(PDO $pdo): bool
{
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        if ($table !== 'schema_migrations') {
            return true;
        }
    }
    return false;
}

function deploy_prune_backups(string $backupDir, int $keep): void
{
    $files = glob($backupDir . '/megahotspot-*.sql') ?: [];
    sort($files, SORT_STRING);
    while (count($files) > $keep) {
        $old = array_shift($files);
        if ($old !== null) {
            @unlink($old);
        }
    }
}

function deploy_pdo_dump(PDO $pdo, string $file): void
{
    $fh = @fopen($file, 'wb');
    if ($fh === false) {
        throw new RuntimeException('Não foi possível abrir o arquivo de backup.');
    }

    try {
        fwrite($fh, "-- Backup MegaHotSpot " . gmdate('c') . "\nSET FOREIGN_KEY_CHECKS=0;\n\n");

        $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
        foreach ($tables as $tableRow) {
            $table = (string) $tableRow[0];
            $ident = '`' . str_replace('`', '``', $table) . '`';

            $create = $pdo->query("SHOW CREATE TABLE {$ident}")->fetch(PDO::FETCH_NUM);
            if (!$create || !isset($create[1])) {
                throw new RuntimeException('Não foi possível ler a estrutura da tabela ' . $table . '.');
            }

            fwrite($fh, "DROP TABLE IF EXISTS {$ident};\n" . $create[1] . ";\n\n");

            $rows = $pdo->query("SELECT * FROM {$ident}");
            while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                $cols = [];
                $vals = [];
                foreach ($row as $col => $val) {
                    $cols[] = '`' . str_replace('`', '``', (string) $col) . '`';
                    $vals[] = $val === null ? 'NULL' : $pdo->quote((string) $val);
                }
                fwrite($fh, "INSERT INTO {$ident} (" . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ");\n");
            }
            fwrite($fh, "\n");
        }

        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
    } finally {
        fclose($fh);
    }
}

/**
 * Gera dump em <base>/backups/megahotspot-AAAAMMDD-HHMMSS.sql.
 * Usa mysqldump se disponível; senão dump via PHP/PDO. Mantém os 10 últimos.
 */
function deploy_backup(PDO $pdo, string $backupDir): string
{
    if (!is_dir($backupDir) && !@mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
        throw new RuntimeException('Não foi possível criar a pasta de backups.');
    }

    $file = $backupDir . '/megahotspot-' . gmdate('Ymd-His') . '.sql';
    $done = false;
    $dumpError = '';

    if (function_exists('exec') && deploy_command_exists('mysqldump')) {
        $host = (string) getenv('DB_HOST');
        $name = (string) getenv('DB_NAME');
        $user = (string) getenv('DB_USER');
        $pass = (string) getenv('DB_PASS');

        $cmd = 'mysqldump'
            . ' --host=' . escapeshellarg($host)
            . ' --user=' . escapeshellarg($user)
            . ' --single-transaction --no-tablespaces --skip-lock-tables'
            . ' ' . escapeshellarg($name)
            . ' > ' . escapeshellarg($file) . ' 2>&1';

        $previous = getenv('MYSQL_PWD');
        putenv('MYSQL_PWD=' . $pass);
        $output = [];
        $code   = 1;
        @exec($cmd, $output, $code);
        if ($previous === false) {
            putenv('MYSQL_PWD');
        } else {
            putenv('MYSQL_PWD=' . $previous);
        }

        if ($code === 0 && is_file($file) && filesize($file) > 0) {
            $done = true;
        } else {
            $dumpError = 'mysqldump retornou código ' . $code;
        }
    }

    if (!$done) {
        @unlink($file);
        deploy_pdo_dump($pdo, $file);
        if (!is_file($file) || filesize($file) === 0) {
            @unlink($file);
            throw new RuntimeException(
                'Falha ao gerar backup do banco' . ($dumpError !== '' ? ' (' . $dumpError . ')' : '') . '.'
            );
        }
    }

    deploy_prune_backups($backupDir, DEPLOY_BACKUPS_TO_KEEP);
    return $file;
}

/**
 * Cria o superadmin inicial somente se a tabela estiver vazia.
 * Nunca recria, nunca reseta senha em deploy.
 */
function deploy_seed_superadmin(PDO $pdo, callable $log): bool
{
    $count = (int) $pdo->query("SELECT COUNT(*) FROM `superadmins`")->fetchColumn();
    if ($count > 0) {
        $log('Seed ignorado: já existe superadmin cadastrado.');
        return false;
    }

    $email = trim((string) getenv('SUPERADMIN_EMAIL'));
    $pass  = (string) getenv('SUPERADMIN_PASSWORD');
    $hash  = password_hash($pass, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare(
        "INSERT INTO `superadmins` (`email`, `password_hash`, `must_change_password`) VALUES (?, ?, 1)"
    );
    $stmt->execute([$email, $hash]);

    $log('Superadmin inicial criado (' . $email . '). A senha inicial vem de SUPERADMIN_PASSWORD e deve ser trocada no primeiro login.');
    return true;
}

/**
 * @param string[] $tables
 * @return string[] tabelas ausentes
 */
function deploy_missing_tables(PDO $pdo, array $tables): array
{
    $missing = [];
    foreach ($tables as $table) {
        if (!migrate_table_exists($pdo, $table)) {
            $missing[] = $table;
        }
    }
    return $missing;
}

// -----------------------------------------------------------------------------
// Execução principal
// -----------------------------------------------------------------------------
$appDir    = dirname(__DIR__);
$envPath   = megahotspot_env_path();
$baseDir   = dirname($envPath);
$lockPath  = $baseDir . '/.megahotspot-deploy.lock';
$statePath = $baseDir . '/.megahotspot-deploy-state.json';
$logPath   = $baseDir . '/.megahotspot-deploy.log';
$backupDir = $baseDir . '/backups';
$migDir    = $appDir . '/sql/migrations';

$log = deploy_logger($logPath);

// 1. Lock (fora de public_html)
$lockHandle = @fopen($lockPath, 'c');
if ($lockHandle === false) {
    fwrite(STDERR, "Não foi possível abrir o arquivo de lock.\n");
    exit(1);
}
if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
    // Outro runner em execução: sai sem fazer nada.
    exit(0);
}

// 2. Detecção de mudança
$state = deploy_read_state($statePath);
$hash  = deploy_compute_hash($appDir);

if (($state['status'] ?? null) === 'ok' && ($state['hash'] ?? null) === $hash) {
    // Nada mudou: sai em silêncio, sem tocar no banco.
    flock($lockHandle, LOCK_UN);
    exit(0);
}

$log('Mudança detectada (hash ' . substr($hash, 0, 12) . ').');

// 3. Validação do ambiente (log apenas com nomes de chaves)
$missing = deploy_validate_env();
if ($missing) {
    $message = 'Variáveis de ambiente obrigatórias ausentes: ' . implode(', ', $missing);
    $log($message);
    deploy_write_state($statePath, [
        'hash'           => $state['hash'] ?? null,
        'status'         => 'failed',
        'updated_at'     => gmdate('c'),
        'migrations_run' => [],
        'error'          => $message,
    ]);
    flock($lockHandle, LOCK_UN);
    exit(2);
}

$migrationsRun = [];

try {
    $pdo = DB::getInstance();

    // 4. Backup antes de migrar (somente se houver migration pendente e dados)
    $pendingBefore = migrate_pending($pdo, $migDir);
    $hasData       = deploy_has_user_tables($pdo);

    if ($pendingBefore) {
        if ($hasData) {
            $backupFile = deploy_backup($pdo, $backupDir);
            $log('Backup gerado antes das migrations: ' . basename($backupFile));
        } else {
            $log('Banco vazio: backup dispensado no primeiro deploy.');
        }
    }

    // 5. Migrations
    $result        = migrate_run($pdo, $migDir, $log);
    $migrationsRun = $result['executed'];

    // 6. Seed do superadmin (somente se vazio)
    deploy_seed_superadmin($pdo, $log);

    // 7. Cache
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }

    // 8. Health interno
    $pendingAfter  = migrate_pending($pdo, $migDir);
    $missingTables = deploy_missing_tables($pdo, DEPLOY_REQUIRED_TABLES);

    if ($pendingAfter) {
        throw new RuntimeException('Health interno falhou: migrations ainda pendentes: ' . implode(', ', $pendingAfter));
    }
    if ($missingTables) {
        throw new RuntimeException('Health interno falhou: tabelas ausentes: ' . implode(', ', $missingTables));
    }

    // 9. Estado final
    deploy_write_state($statePath, [
        'hash'            => $hash,
        'status'          => 'ok',
        'updated_at'      => gmdate('c'),
        'migrations_run'  => $migrationsRun,
        'baseline_marked' => $result['baseline_marked'],
        'error'           => null,
    ]);

    $log('Deploy concluído com sucesso.');
    flock($lockHandle, LOCK_UN);
    exit(0);
} catch (Throwable $e) {
    $log('FALHA: ' . $e->getMessage());
    deploy_write_state($statePath, [
        'hash'           => $state['hash'] ?? null,
        'status'         => 'failed',
        'updated_at'     => gmdate('c'),
        'migrations_run' => $migrationsRun,
        'error'          => $e->getMessage(),
    ]);
    flock($lockHandle, LOCK_UN);
    exit(1);
}
