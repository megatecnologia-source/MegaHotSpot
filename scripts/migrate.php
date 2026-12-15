<?php
/**
 * scripts/migrate.php
 * Motor de migrations reutilizável (Sprint 10 — deploy automático).
 *
 * - Chamado por scripts/deploy_runner.php (função migrate_run()).
 * - Também pode ser executado manualmente em dev:
 *     php scripts/migrate.php            # aplica migrations pendentes
 *     php scripts/migrate.php --status   # apenas lista o estado
 *
 * Regras:
 * - Controle em `schema_migrations` (migration UNIQUE, checksum SHA-256, applied_at).
 * - Migration já aplicada nunca pode ser editada (checksum divergente = erro).
 * - Baseline: `000_schema_inicial.sql` contém o schema final completo. Quando é a
 *   primeira execução em banco vazio (ou já no schema final, legado), o motor
 *   aplica a 000 e registra 001..012 como aplicadas (ver README).
 * - Nunca usa DROP TABLE; a 000 é idempotente (CREATE TABLE IF NOT EXISTS).
 */

const MIGRATE_BASELINE_FILE = '000_schema_inicial.sql';

/**
 * Migrations históricas já embutidas no baseline 000.
 * Apenas 001..012 são marcadas como aplicadas na primeira execução.
 * Migrations posteriores (013+) são executadas normalmente.
 */
function migrate_is_historical_baseline(string $name): bool
{
    return preg_match('/^0(\d{2})_/', $name, $m) === 1
        && (int) $m[1] >= 1
        && (int) $m[1] <= 12;
}

/**
 * Lista migrations *.sql em ordem alfabética (000, 001, ...).
 *
 * @return array<string,string> nome do arquivo => caminho absoluto
 */
function migrate_list(string $dir): array
{
    $dir   = rtrim($dir, '/\\');
    $files = glob($dir . '/*.sql') ?: [];
    sort($files, SORT_STRING);

    $out = [];
    foreach ($files as $file) {
        $out[basename($file)] = $file;
    }
    return $out;
}

function migrate_checksum(string $path): string
{
    $sum = hash_file('sha256', $path);
    if ($sum === false) {
        throw new RuntimeException('Não foi possível calcular checksum da migration: ' . basename($path));
    }
    return $sum;
}

function migrate_ensure_table(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `schema_migrations` (
            `id`         INT AUTO_INCREMENT PRIMARY KEY,
            `migration`  VARCHAR(255) NOT NULL UNIQUE,
            `checksum`   CHAR(64) NOT NULL,
            `applied_at` DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

/**
 * @return array<string,string> migration => checksum aplicado
 */
function migrate_applied(PDO $pdo): array
{
    migrate_ensure_table($pdo);
    $rows = $pdo->query("SELECT `migration`, `checksum` FROM `schema_migrations`")->fetchAll(PDO::FETCH_ASSOC);

    $map = [];
    foreach ($rows as $row) {
        $map[(string) $row['migration']] = (string) $row['checksum'];
    }
    return $map;
}

/**
 * Lista os nomes das migrations ainda pendentes (sem alterar o banco).
 *
 * @return string[]
 */
function migrate_pending(PDO $pdo, string $dir): array
{
    $files   = migrate_list($dir);
    $applied = migrate_applied($pdo);

    $pending = [];
    foreach ($files as $name => $path) {
        if (!isset($applied[$name])) {
            $pending[] = $name;
        }
    }
    return $pending;
}

function migrate_table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
    );
    $stmt->execute([$table]);
    return (int) $stmt->fetchColumn() > 0;
}

function migrate_column_exists(PDO $pdo, string $table, string $column): bool
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !migrate_table_exists($pdo, $table)) {
        return false;
    }
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
    );
    $stmt->execute([$table, $column]);
    return (int) $stmt->fetchColumn() > 0;
}

/**
 * Verifica se o banco já está no schema final da Sprint 8 (para baseline seguro).
 */
function migrate_db_is_final_schema(PDO $pdo): bool
{
    $tables = [
        'superadmins',
        'estabelecimentos',
        'locations',
        'usuarios_admin',
        'leads',
        'consents',
        'audit_logs',
        'visits',
    ];
    foreach ($tables as $table) {
        if (!migrate_table_exists($pdo, $table)) {
            return false;
        }
    }

    return migrate_column_exists($pdo, 'leads', 'cpf_hash')
        && migrate_column_exists($pdo, 'leads', 'location_id')
        && migrate_column_exists($pdo, 'estabelecimentos', 'mikrotik_api_pass_encrypted');
}

/**
 * Divide um arquivo SQL em statements, respeitando aspas e comentários.
 * Não suporta DELIMITER (não usado nas migrations do projeto).
 *
 * @return string[]
 */
function migrate_split_sql(string $sql): array
{
    $statements = [];
    $current    = '';
    $len        = strlen($sql);
    $inSingle   = false;
    $inDouble   = false;
    $inBacktick = false;
    $inLine     = false;
    $inBlock    = false;

    for ($i = 0; $i < $len; $i++) {
        $ch   = $sql[$i];
        $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

        if ($inLine) {
            if ($ch === "\n") {
                $inLine = false;
                $current .= $ch;
            }
            continue;
        }

        if ($inBlock) {
            if ($ch === '*' && $next === '/') {
                $inBlock = false;
                $i++;
            }
            continue;
        }

        if ($inSingle) {
            $current .= $ch;
            if ($ch === '\\' && $next !== '') {
                $current .= $next;
                $i++;
            } elseif ($ch === "'") {
                if ($next === "'") {
                    $current .= $next;
                    $i++;
                } else {
                    $inSingle = false;
                }
            }
            continue;
        }

        if ($inDouble) {
            $current .= $ch;
            if ($ch === '\\' && $next !== '') {
                $current .= $next;
                $i++;
            } elseif ($ch === '"') {
                if ($next === '"') {
                    $current .= $next;
                    $i++;
                } else {
                    $inDouble = false;
                }
            }
            continue;
        }

        if ($inBacktick) {
            $current .= $ch;
            if ($ch === '`') {
                $inBacktick = false;
            }
            continue;
        }

        // Comentários de linha: "-- " (com espaço/tab/EOL) ou "#"
        if ($ch === '-' && $next === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]))) {
            $inLine = true;
            $i++;
            continue;
        }
        if ($ch === '#') {
            $inLine = true;
            continue;
        }
        if ($ch === '/' && $next === '*') {
            $inBlock = true;
            $i++;
            continue;
        }

        if ($ch === "'") {
            $inSingle = true;
            $current .= $ch;
            continue;
        }
        if ($ch === '"') {
            $inDouble = true;
            $current .= $ch;
            continue;
        }
        if ($ch === '`') {
            $inBacktick = true;
            $current .= $ch;
            continue;
        }

        if ($ch === ';') {
            $trimmed = trim($current);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $current = '';
            continue;
        }

        $current .= $ch;
    }

    $trimmed = trim($current);
    if ($trimmed !== '') {
        $statements[] = $trimmed;
    }

    return $statements;
}

function migrate_record(PDO $pdo, string $name, string $checksum): void
{
    $stmt = $pdo->prepare(
        "INSERT INTO `schema_migrations` (`migration`, `checksum`, `applied_at`) VALUES (?, ?, UTC_TIMESTAMP())"
    );
    $stmt->execute([$name, $checksum]);
}

function migrate_execute_file(PDO $pdo, string $path): void
{
    $sql = file_get_contents($path);
    if ($sql === false) {
        throw new RuntimeException('Não foi possível ler a migration: ' . basename($path));
    }

    $statements = migrate_split_sql($sql);
    $index      = 0;
    foreach ($statements as $statement) {
        $index++;
        try {
            $pdo->exec($statement);
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Erro na migration ' . basename($path) . " (statement {$index}/" . count($statements) . '): ' . $e->getMessage(),
                0,
                $e
            );
        }
    }
}

/**
 * Executa as migrations pendentes.
 *
 * @param callable|null $log function(string $message): void
 * @return array{executed:string[],baseline_marked:string[]}
 */
function migrate_run(PDO $pdo, string $dir, ?callable $log = null, bool $allowBaseline = true): array
{
    $log = $log ?? static function (string $m): void {};
    migrate_ensure_table($pdo);

    $files   = migrate_list($dir);
    $applied = migrate_applied($pdo);

    // 1. Integridade das migrations já aplicadas
    foreach ($applied as $name => $checksum) {
        if (isset($files[$name]) && migrate_checksum($files[$name]) !== $checksum) {
            throw new RuntimeException(
                "Migration já aplicada foi alterada: {$name}. Crie uma migration nova em vez de editar a existente."
            );
        }
    }

    $pending = [];
    foreach ($files as $name => $path) {
        if (!isset($applied[$name])) {
            $pending[] = $name;
        }
    }

    $result = ['executed' => [], 'baseline_marked' => []];

    if (!$pending) {
        $log('Nenhuma migration pendente.');
        return $result;
    }

    $isFirstRun = empty($applied);

    // 2. Primeiro run: baseline 000 cria o schema final e marca 001..012
    if ($isFirstRun && $allowBaseline && isset($files[MIGRATE_BASELINE_FILE])) {
        $emptyDb    = !migrate_table_exists($pdo, 'superadmins');
        $finalDb    = $emptyDb || migrate_db_is_final_schema($pdo);

        if (!$finalDb) {
            throw new RuntimeException(
                'Banco existente está em schema anterior ao baseline (Sprint 7 ou anterior). '
                . 'Atualize manualmente seguindo sql/migrations/README.md antes de ativar o deploy automático.'
            );
        }

        $baseline = MIGRATE_BASELINE_FILE;
        $log('Aplicando baseline ' . $baseline . ' (' . ($emptyDb ? 'banco vazio' : 'banco legado já no schema final') . ').');
        migrate_execute_file($pdo, $files[$baseline]);
        migrate_record($pdo, $baseline, migrate_checksum($files[$baseline]));
        $applied[$baseline] = migrate_checksum($files[$baseline]);
        $result['executed'][] = $baseline;

        foreach ($files as $name => $path) {
            if ($name === $baseline || isset($applied[$name])) {
                continue;
            }
            if (!migrate_is_historical_baseline($name)) {
                continue;
            }
            migrate_record($pdo, $name, migrate_checksum($path));
            $applied[$name] = migrate_checksum($path);
            $result['baseline_marked'][] = $name;
        }

        $log('Baseline aplicado; ' . count($result['baseline_marked']) . ' migration(s) anterior(es) marcada(s) como aplicadas.');
    }

    // 3. Execução incremental normal (inclui migrations posteriores ao baseline)
    foreach ($files as $name => $path) {
        if (isset($applied[$name])) {
            continue;
        }
        $log('Aplicando migration ' . $name . '...');
        migrate_execute_file($pdo, $path);
        migrate_record($pdo, $name, migrate_checksum($path));
        $result['executed'][] = $name;
    }

    $log('Migrations aplicadas nesta rodada: ' . count($result['executed']) . '.');
    return $result;
}

// -----------------------------------------------------------------------------
// CLI manual (não executa quando incluído pelo deploy_runner)
// -----------------------------------------------------------------------------
if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    require_once __DIR__ . '/../config/env.php';
    require_once __DIR__ . '/../config/db.php';

    try {
        $pdo = DB::getInstance();
        $dir = __DIR__ . '/../sql/migrations';

        if (in_array('--status', $argv ?? [], true)) {
            $applied = migrate_applied($pdo);
            $pending = migrate_pending($pdo, $dir);
            echo 'Aplicadas: ' . count($applied) . PHP_EOL;
            foreach (array_keys(migrate_list($dir)) as $name) {
                echo (isset($applied[$name]) ? '[x] ' : '[ ] ') . $name . PHP_EOL;
            }
            echo 'Pendentes: ' . count($pending) . PHP_EOL;
            exit(0);
        }

        $result = migrate_run($pdo, $dir, static function (string $m): void {
            echo $m . PHP_EOL;
        });
        echo 'Executadas: ' . (count($result['executed']) ? implode(', ', $result['executed']) : 'nenhuma') . PHP_EOL;
        echo 'Marcadas no baseline: ' . (count($result['baseline_marked']) ? implode(', ', $result['baseline_marked']) : 'nenhuma') . PHP_EOL;
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, 'Erro: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
}
