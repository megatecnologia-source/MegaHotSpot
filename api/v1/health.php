<?php
/**
 * api/v1/health.php
 * Health check público para o deploy automático (Sprint 10).
 * GET /api/v1/health (via api/v1/.htaccess) ou /api/v1/health.php
 *
 * Responde JSON genérico: sucesso quando banco + ambiente estão ok,
 * erro genérico (503) caso contrário. Sem segredo, sem caminho, sem versão.
 *
 * O campo `build` é um fingerprint público (12 primeiros hex do SHA-256 de
 * config/app.php). Ele existe para o deploy-check externo detectar produção
 * rodando uma versão antiga (ex.: branch de deploy diferente da main).
 */

require_once __DIR__ . '/../../config/env.php';
require_once __DIR__ . '/../../config/crypto.php';
require_once __DIR__ . '/../../config/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET' && $method !== 'HEAD') {
    http_response_code(405);
    echo json_encode(['status' => 'error']);
    exit;
}

$requiredTables = [
    'superadmins',
    'estabelecimentos',
    'locations',
    'leads',
    'visits',
    'consents',
    'audit_logs',
    'usuarios_admin',
    'schema_migrations',
];

/**
 * Fingerprint do código implantado: SHA-256 de config/app.php (12 hex).
 * Lido direto do disco, sem depender de opcache, para refletir o arquivo
 * que realmente está em public_html/.
 */
function megahotspot_build_id(): string
{
    $appFile = dirname(__DIR__, 2) . '/config/app.php';
    clearstatcache(true, $appFile);
    $source = @file_get_contents($appFile);

    return is_string($source) && $source !== ''
        ? substr(hash('sha256', $source), 0, 12)
        : 'unknown';
}

try {
    // Ambiente: chave de criptografia precisa ser válida (fail-closed).
    get_encryption_key();

    // Banco: conexão + tabelas esperadas.
    $pdo = DB::getInstance();
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
    );
    foreach ($requiredTables as $table) {
        $stmt->execute([$table]);
        if ((int) $stmt->fetchColumn() === 0) {
            throw new RuntimeException('Estrutura do banco incompleta.');
        }
    }

    http_response_code(200);
    echo json_encode(['status' => 'ok', 'build' => megahotspot_build_id()]);
} catch (Throwable $e) {
    http_response_code(503);
    echo json_encode(['status' => 'error']);
}
