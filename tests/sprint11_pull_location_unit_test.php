<?php
/**
 * tests/sprint11_pull_location_unit_test.php
 * Regressão do hotfix de pull/localização (Sprint 11).
 *
 * Cobre, sem MySQL (SQLite em memória quando a extensão está disponível):
 *   - token legado do estabelecimento resolve para a única unidade ativa
 *     (lead deixa de nascer com location_id NULL / "Padrão");
 *   - com 0 ou 2+ unidades ativas o fallback continua NULL;
 *   - username gerado no escopo correto: unidade quando há unidade, estabelecimento
 *     inteiro quando o token é legado (evita dois usuários iguais no mesmo roteador);
 *   - normalização de username com TRIM/caixa (dados legados não viram colisão 1062);
 *   - persistência do username em lead legado (inclusive username só com espaços);
 *   - is_duplicate_key_error reconhece MySQL 1062 e SQLite UNIQUE;
 *   - log_internal_error grava no servidor e mascara CPF de 11 dígitos.
 *
 * Uso:
 *   php tests/sprint11_pull_location_unit_test.php
 *
 * Sem pdo_sqlite, os blocos que dependem de banco são marcados como SKIP e o teste
 * continua válido para os helpers puros (roda no PHP do host e no Docker).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/crypto.php';

$passed = 0;
$failed = 0;
$skipped = 0;

function pl_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

function pl_skip(string $label): void
{
    global $skipped;
    $skipped++;
    echo "[SKIP] {$label}\n";
}

// -----------------------------------------------------------------------------
// Helpers puros
// -----------------------------------------------------------------------------
pl_assert(normalize_username_first_name('Emanuel Silva') === 'emanuel', 'normaliza primeiro nome');
pl_assert(normalize_username_first_name('João Pedro') === 'joao', 'remove acento do primeiro nome');
pl_assert(normalize_username_first_name('123 !!!') === 'cliente', 'fallback cliente');

$dupMysql = new PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'emanuel1234' for key 'leads.uq_leads_estab_location_username'");
$dupMysql->errorInfo = ['23000', 1062, "Duplicate entry 'emanuel1234' for key 'leads.uq_leads_estab_location_username'"];
pl_assert(is_duplicate_key_error($dupMysql), 'reconhece duplicidade MySQL 1062 do username');

$dupSqlite = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: leads.estabelecimento_id, leads.location_id, leads.hotspot_username');
pl_assert(is_duplicate_key_error($dupSqlite), 'reconhece duplicidade SQLite do username');

$other = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry x for key leads.uq_lead_por_estabelecimento_hash');
pl_assert(!is_duplicate_key_error($other), 'não confunde duplicidade de CPF com username');

// -----------------------------------------------------------------------------
// log_internal_error: grava e mascara CPF
// -----------------------------------------------------------------------------
$logPath = dirname(__DIR__) . '/logs/app.log';
$logsDir = dirname($logPath);

if (!is_dir($logsDir) || !is_writable($logsDir)) {
    pl_skip('log_internal_error (logs/ sem permissão de escrita)');
} else {
    $logBefore = is_file($logPath) ? (string) file_get_contents($logPath) : null;

    try {
        log_internal_error('teste unitario', new RuntimeException('falha com cpf 01234567890 e username emanuel4737'));
        pl_assert(is_file($logPath), 'log_internal_error cria logs/app.log');
        $logNow = is_file($logPath) ? (string) file_get_contents($logPath) : '';
        pl_assert(strpos($logNow, 'teste unitario') !== false, 'log_internal_error registra o contexto');
        pl_assert(strpos($logNow, '01234567890') === false, 'log_internal_error mascara CPF de 11 dígitos');
        pl_assert(strpos($logNow, '***') !== false, 'log_internal_error deixa o marcador de máscara');
    } finally {
        // Restaura o arquivo para não deixar lixo de teste no workspace.
        if ($logBefore === null) {
            @unlink($logPath);
        } else {
            @file_put_contents($logPath, $logBefore);
        }
    }
}

// -----------------------------------------------------------------------------
// Blocos com banco (SQLite em memória)
// -----------------------------------------------------------------------------
if (!extension_loaded('pdo_sqlite')) {
    pl_skip('testes de banco (pdo_sqlite ausente neste PHP)');
} else {
    $pdo = new PDO('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $pdo->exec("
        CREATE TABLE estabelecimentos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            cliente_token TEXT NOT NULL UNIQUE,
            nome TEXT NOT NULL,
            lgpd_texto_consentimento TEXT,
            mikrotik_ip TEXT NOT NULL DEFAULT '',
            mikrotik_port INTEGER NOT NULL DEFAULT 443,
            mikrotik_api_user TEXT NOT NULL DEFAULT '',
            mikrotik_api_pass TEXT NOT NULL DEFAULT '',
            mikrotik_api_pass_encrypted TEXT,
            mikrotik_profile TEXT NOT NULL DEFAULT 'hotspot-guest',
            ativo INTEGER NOT NULL DEFAULT 1
        )
    ");
    $pdo->exec("
        CREATE TABLE locations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            estabelecimento_id INTEGER NOT NULL,
            cliente_token TEXT NOT NULL UNIQUE,
            nome TEXT NOT NULL,
            mikrotik_ip TEXT NOT NULL DEFAULT '',
            mikrotik_port INTEGER NOT NULL DEFAULT 443,
            mikrotik_api_user TEXT NOT NULL DEFAULT '',
            mikrotik_api_pass_encrypted TEXT,
            mikrotik_profile TEXT NOT NULL DEFAULT 'hotspot-guest',
            redirect_url TEXT,
            ativo INTEGER NOT NULL DEFAULT 1
        )
    ");
    $pdo->exec("
        CREATE TABLE leads (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            estabelecimento_id INTEGER NOT NULL,
            location_id INTEGER,
            hotspot_username TEXT,
            nome TEXT NOT NULL,
            whatsapp TEXT NOT NULL,
            senha_hotspot_encrypted TEXT,
            mikrotik_sync_status TEXT NOT NULL DEFAULT 'pending'
        )
    ");
    $pdo->exec("CREATE UNIQUE INDEX uq_leads_estab_location_username ON leads (estabelecimento_id, location_id, hotspot_username)");

    // Estabelecimento com UMA unidade ativa
    $pdo->exec("INSERT INTO estabelecimentos (id, cliente_token, nome, mikrotik_ip, mikrotik_api_pass, mikrotik_profile)
                VALUES (1, 'estab-1', 'Loja Um', '10.9.9.9', 'segredo-legado', 'hotspot-guest')");
    $pdo->exec("INSERT INTO locations (id, estabelecimento_id, cliente_token, nome, mikrotik_ip, mikrotik_profile, redirect_url, ativo)
                VALUES (11, 1, 'loc-11', 'Unidade Centro', '192.168.1.10', 'hotspot-loja', 'https://promo.example/centro', 1)");

    $ctxEstab = resolve_token_context($pdo, 'estab-1');
    pl_assert($ctxEstab !== null, 'token do estabelecimento resolve contexto');
    pl_assert((int) ($ctxEstab['location_id'] ?? 0) === 11, 'fallback do estabelecimento assume a única unidade ativa');
    pl_assert(($ctxEstab['location_nome'] ?? '') === 'Unidade Centro', 'fallback usa o nome da unidade');
    pl_assert(($ctxEstab['mikrotik_ip'] ?? '') === '192.168.1.10', 'fallback usa IP da unidade quando preenchido');
    pl_assert(($ctxEstab['mikrotik_profile'] ?? '') === 'hotspot-loja', 'fallback usa profile da unidade');
    pl_assert(($ctxEstab['redirect_url'] ?? '') === 'https://promo.example/centro', 'fallback usa redirect da unidade');

    $ctxLoc = resolve_token_context($pdo, 'loc-11');
    pl_assert((int) ($ctxLoc['location_id'] ?? 0) === 11, 'token da unidade continua resolvendo direto');

    // Estabelecimento com duas unidades ativas: fallback permanece NULL (ambíguo)
    $pdo->exec("INSERT INTO estabelecimentos (id, cliente_token, nome) VALUES (2, 'estab-2', 'Loja Dois')");
    $pdo->exec("INSERT INTO locations (id, estabelecimento_id, cliente_token, nome, ativo)
                VALUES (21, 2, 'loc-21', 'Unidade A', 1), (22, 2, 'loc-22', 'Unidade B', 1), (23, 2, 'loc-23', 'Unidade C', 0)");
    $ctxMulti = resolve_token_context($pdo, 'estab-2');
    pl_assert($ctxMulti !== null && $ctxMulti['location_id'] === null, 'fallback com 2+ unidades ativas mantém location_id NULL');

    // Estabelecimento sem unidade ativa
    $pdo->exec("INSERT INTO estabelecimentos (id, cliente_token, nome) VALUES (3, 'estab-3', 'Loja Três')");
    $pdo->exec("INSERT INTO locations (id, estabelecimento_id, cliente_token, nome, ativo) VALUES (31, 3, 'loc-31', 'Inativa', 0)");
    $ctxNone = resolve_token_context($pdo, 'estab-3');
    pl_assert($ctxNone !== null && $ctxNone['location_id'] === null, 'fallback sem unidade ativa mantém location_id NULL');

    // Unidade ativa ainda sem MikroTik próprio: usa a configuração do estabelecimento
    $pdo->exec("INSERT INTO estabelecimentos (id, cliente_token, nome, mikrotik_ip, mikrotik_port, mikrotik_profile)
                VALUES (4, 'estab-4', 'Loja Quatro', '10.8.8.8', 8728, 'hotspot-estab')");
    $pdo->exec("INSERT INTO locations (id, estabelecimento_id, cliente_token, nome, ativo)
                VALUES (41, 4, 'loc-41', 'Unidade Sem Router', 1)");
    $ctxNoRouter = resolve_token_context($pdo, 'estab-4');
    pl_assert((int) ($ctxNoRouter['location_id'] ?? 0) === 41, 'unidade sem router ainda é adotada pelo fallback');
    pl_assert(($ctxNoRouter['mikrotik_ip'] ?? '') === '10.8.8.8', 'unidade sem IP próprio mantém IP do estabelecimento');
    pl_assert((int) ($ctxNoRouter['mikrotik_port'] ?? 0) === 8728, 'unidade sem IP próprio mantém porta do estabelecimento');
    pl_assert(($ctxNoRouter['mikrotik_profile'] ?? '') === 'hotspot-estab', 'unidade sem IP próprio mantém profile do estabelecimento');

    pl_assert(establishment_single_active_location($pdo, 1) !== null, 'unidade única detectada');
    pl_assert(establishment_single_active_location($pdo, 2) === null, 'duas unidades ativas não são "única"');
    pl_assert(establishment_single_active_location($pdo, 3) === null, 'somente unidade inativa não conta');

    // -------------------------------------------------------------------------
    // Geração de username por escopo
    // -------------------------------------------------------------------------
    $pdo->exec("INSERT INTO leads (estabelecimento_id, location_id, hotspot_username, nome, whatsapp)
                VALUES (1, 11, 'emanuel4737', 'Emanuel Um', '11987654737')");

    pl_assert(
        generate_hotspot_username($pdo, 1, 11, 'Emanuel Dois', '11987654737') === 'emanuel47372',
        'colisão na mesma unidade recebe sufixo'
    );
    pl_assert(
        generate_hotspot_username($pdo, 1, null, 'Emanuel Dois', '11987654737') === 'emanuel47372',
        'escopo do estabelecimento (token legado) também evita colisão entre unidades'
    );

    $pdo->exec("INSERT INTO leads (estabelecimento_id, location_id, hotspot_username, nome, whatsapp)
                VALUES (1, 12, 'carla5678', 'Carla Outra Unidade', '11987655678')");
    pl_assert(
        generate_hotspot_username($pdo, 1, 11, 'Carla Nova', '11987655678') === 'carla5678',
        'username de outra unidade não bloqueia a unidade atual'
    );

    // Dados legados com espaço à direita / caixa alta
    $pdo->exec("INSERT INTO leads (estabelecimento_id, location_id, hotspot_username, nome, whatsapp)
                VALUES (1, 11, 'JOSE1234 ', 'José Legado', '1199991234')");
    pl_assert(
        generate_hotspot_username($pdo, 1, 11, 'José Novo', '1199991234') === 'jose12342',
        'username legado com espaço/caixa alta é tratado como colisão'
    );

    // -------------------------------------------------------------------------
    // Persistência do username em lead legado
    // -------------------------------------------------------------------------
    $pdo->exec("INSERT INTO leads (estabelecimento_id, location_id, hotspot_username, nome, whatsapp)
                VALUES (1, 11, NULL, 'Maria Legada', '11988881234')");
    $leadId = (int) $pdo->lastInsertId();
    $stmt = $pdo->prepare("SELECT id, estabelecimento_id, location_id, hotspot_username, nome, whatsapp FROM leads WHERE id = ?");
    $stmt->execute([$leadId]);
    $lead = $stmt->fetch();

    $username = ensure_lead_hotspot_username($pdo, $lead);
    pl_assert($username === 'maria1234', 'lead legado ganha username nome+4 dígitos');
    $stmtUser = $pdo->prepare("SELECT hotspot_username FROM leads WHERE id = ?");
    $stmtUser->execute([$leadId]);
    pl_assert((string) $stmtUser->fetchColumn() === 'maria1234', 'username é persistido no banco');

    // Username só com espaços deve ser tratado como vazio
    $pdo->exec("INSERT INTO leads (estabelecimento_id, location_id, hotspot_username, nome, whatsapp)
                VALUES (1, 11, '   ', 'Ana Legada', '11977771234')");
    $anaId = (int) $pdo->lastInsertId();
    $stmt->execute([$anaId]);
    $ana = $stmt->fetch();
    $anaUser = ensure_lead_hotspot_username($pdo, $ana);
    pl_assert($anaUser === 'ana1234', 'username só com espaços é regenerado');
    $stmtUser->execute([$anaId]);
    pl_assert((string) $stmtUser->fetchColumn() === 'ana1234', 'username regenerado é persistido');

    // Username já existente é reutilizado sem nova gravação
    pl_assert(ensure_lead_hotspot_username($pdo, array_merge($lead, ['hotspot_username' => 'maria1234'])) === 'maria1234', 'username existente é reutilizado');
}

// -----------------------------------------------------------------------------
// Resultado
// -----------------------------------------------------------------------------
echo "sprint11_pull_location_unit_test: {$passed} passed, {$failed} failed, {$skipped} skipped\n";

exit($failed > 0 ? 1 : 0);
