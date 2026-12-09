<?php
/**
 * scripts/migrate_encrypt_existing.php
 * Script idempotente (CLI) para criptografar registros legados após aplicar a migration 008.
 * Requer variáveis de ambiente DB_HOST, DB_NAME, DB_USER, DB_PASS e APP_ENCRYPTION_KEY.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Execução permitida apenas via CLI.\n");
}

require_once __DIR__ . '/../config/crypto.php';
require_once __DIR__ . '/../config/db.php';

try {
    // Valida chave antes de tocar no banco (fail-closed)
    get_encryption_key();
    $pdo = DB::getInstance();

    $pdo->beginTransaction();

    // 1. Estabelecimentos: migrar mikrotik_api_pass para mikrotik_api_pass_encrypted
    $stmtEst = $pdo->query("
        SELECT id, mikrotik_api_pass
        FROM estabelecimentos
        WHERE mikrotik_api_pass IS NOT NULL AND mikrotik_api_pass <> ''
          AND (mikrotik_api_pass_encrypted IS NULL OR mikrotik_api_pass_encrypted = '')
    ");
    $estUpdated = 0;
    $updEst     = $pdo->prepare("
        UPDATE estabelecimentos
        SET mikrotik_api_pass_encrypted = :enc, mikrotik_api_pass = ''
        WHERE id = :id
    ");
    foreach ($stmtEst->fetchAll() as $row) {
        $updEst->execute([
            ':enc' => encrypt_value((string) $row['mikrotik_api_pass']),
            ':id'  => (int) $row['id'],
        ]);
        $estUpdated++;
    }

    // 2. Locations já criadas com cópia da senha criptografada: limpar qualquer resíduo se necessário
    // 3. Leads: migrar cpf e senha_hotspot para colunas criptografadas + cpf_hash + cpf_last4
    $stmtLeads = $pdo->query("
        SELECT id, cpf, senha_hotspot
        FROM leads
        WHERE (cpf_encrypted IS NULL OR cpf_hash IS NULL)
           OR (senha_hotspot IS NOT NULL AND senha_hotspot <> '' AND senha_hotspot_encrypted IS NULL)
    ");
    $leadUpdated = 0;
    $updLead     = $pdo->prepare("
        UPDATE leads
        SET cpf = COALESCE(:cpf_masked, cpf),
            cpf_encrypted = COALESCE(:cpf_enc, cpf_encrypted),
            cpf_last4 = COALESCE(:cpf_last4, cpf_last4),
            cpf_hash = COALESCE(:cpf_hash, cpf_hash),
            senha_hotspot_encrypted = COALESCE(:senha_enc, senha_hotspot_encrypted),
            senha_hotspot = NULL
        WHERE id = :id
    ");

    foreach ($stmtLeads->fetchAll() as $lead) {
        $cpfDigits = normalize_cpf((string) ($lead['cpf'] ?? ''));
        $hasFullCpf = strlen($cpfDigits) === 11 && strpos((string) $lead['cpf'], '*') === false;

        $cpfMasked = $hasFullCpf ? mask_cpf(cpf_last4($cpfDigits)) : null;
        $cpfEnc    = $hasFullCpf ? encrypt_value($cpfDigits) : null;
        $cpfL4     = $hasFullCpf ? cpf_last4($cpfDigits) : null;
        $cpfHash   = $hasFullCpf ? hash_cpf($cpfDigits) : null;

        $senhaPlain = (string) ($lead['senha_hotspot'] ?? '');
        $senhaEnc   = $senhaPlain !== '' ? encrypt_value($senhaPlain) : null;

        $updLead->execute([
            ':cpf_masked' => $cpfMasked,
            ':cpf_enc'    => $cpfEnc,
            ':cpf_last4'  => $cpfL4,
            ':cpf_hash'   => $cpfHash,
            ':senha_enc'  => $senhaEnc,
            ':id'         => (int) $lead['id'],
        ]);
        $leadUpdated++;
    }

    $pdo->commit();
    echo "Migração concluída: {$estUpdated} estabelecimento(s) e {$leadUpdated} lead(s) criptografados.\n";
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Erro na migração de criptografia: " . $e->getMessage() . "\n");
    exit(1);
}
