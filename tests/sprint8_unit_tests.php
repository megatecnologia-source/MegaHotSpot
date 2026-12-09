<?php
/**
 * tests/sprint8_unit_tests.php
 * Testes unitários offline para helpers de segurança, criptografia e validação da Sprint 8.
 * Executar com: php tests/sprint8_unit_tests.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/crypto.php';
require_once __DIR__ . '/../config/app.php';

$passed = 0;
$failed = 0;

function assert_true(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "FAIL: {$label}\n");
    }
}

// 1. DB fail-closed sem variáveis de ambiente
putenv('DB_HOST=');
putenv('DB_NAME=');
putenv('DB_USER=');
putenv('DB_PASS=');
try {
    DB::getInstance();
    assert_true(false, 'DB::getInstance deve falhar sem env vars');
} catch (Throwable $e) {
    assert_true($e->getMessage() === 'Falha na conexão com o banco de dados.', 'DB::getInstance retorna erro genérico sem vazar variáveis');
}

// 2. Crypto fail-closed sem APP_ENCRYPTION_KEY
putenv('APP_ENCRYPTION_KEY=');
try {
    encrypt_value('52998224725');
    assert_true(false, 'encrypt_value deve falhar sem APP_ENCRYPTION_KEY');
} catch (Throwable $e) {
    assert_true(true, 'encrypt_value falha fechado sem chave');
}

putenv('APP_ENCRYPTION_KEY=invalid-key');
try {
    decrypt_value('v1:abc');
    assert_true(false, 'decrypt_value deve falhar com chave inválida');
} catch (Throwable $e) {
    assert_true(true, 'decrypt_value falha fechado com chave inválida');
}

// 3. Crypto AES-256-GCM ida e volta + IV aleatório + integridade GCM
$testKey = base64_encode(random_bytes(32));
putenv('APP_ENCRYPTION_KEY=' . $testKey);

$enc1 = encrypt_value('52998224725');
$enc2 = encrypt_value('52998224725');
assert_true(strpos($enc1, 'v1:') === 0, 'encrypt_value usa prefixo v1:');
assert_true($enc1 !== $enc2, 'encrypt_value gera IV aleatório diferente a cada chamada');
assert_true(decrypt_value($enc1) === '52998224725', 'decrypt_value recupera CPF original');
assert_true(decrypt_value($enc2) === '52998224725', 'decrypt_value recupera segundo ciphertext');

// Adulteração de ciphertext deve falhar autenticação GCM
$tampered = substr($enc1, 0, -2) . (substr($enc1, -2) === 'AA' ? 'BB' : 'AA');
assert_true(decrypt_value($tampered) === null, 'decrypt_value rejeita payload adulterado');

// 4. CPF hash e máscara
assert_true(normalize_cpf('529.982.247-25') === '52998224725', 'normalize_cpf remove máscara');
assert_true(hash_cpf('529.982.247-25') === hash('sha256', '52998224725'), 'hash_cpf calcula SHA-256 determinístico');
assert_true(cpf_last4('529.982.247-25') === '4725', 'cpf_last4 extrai últimos 4 dígitos');
assert_true(mask_cpf('4725') === '***.***.***-4725', 'mask_cpf formata com últimos 4 dígitos');
assert_true(mask_cpf(null) === '***.***.***-**', 'mask_cpf fallback seguro');

// 5. Validações de cadastro (8.9)
assert_true(is_valid_cpf('52998224725') === true, 'is_valid_cpf aceita CPF válido');
assert_true(is_valid_cpf('11111111111') === false, 'is_valid_cpf rejeita dígitos repetidos');
assert_true(is_valid_cpf('52998224720') === false, 'is_valid_cpf rejeita DV inválido');

assert_true(parse_instagram('') === null, 'Instagram vazio retorna null (opcional)');
assert_true(parse_instagram(null) === null, 'Instagram null retorna null (opcional)');
assert_true(parse_instagram('joao.silva_99') === 'joao.silva_99', 'Instagram válido aceito');
assert_true(parse_instagram('@joao') === false, 'Instagram com @ inicial rejeitado');
assert_true(parse_instagram('joao silva') === false, 'Instagram com espaço rejeitado');

$validBirth = (new DateTimeImmutable('-20 years'))->format('Y-m-d');
$under13    = (new DateTimeImmutable('-10 years'))->format('Y-m-d');
$future     = (new DateTimeImmutable('+1 day'))->format('Y-m-d');
assert_true(is_valid_birthdate($validBirth) === true, 'Data nascimento >= 13 anos aceita');
assert_true(is_valid_birthdate($under13) === false, 'Data nascimento < 13 anos rejeitada');
assert_true(is_valid_birthdate($future) === false, 'Data futura rejeitada');
assert_true(is_valid_birthdate('2026-02-30') === false, 'Data inexistente rejeitada');

assert_true(is_valid_gender('feminino') === true, 'Gênero feminino aceito');
assert_true(is_valid_gender('prefiro_nao_informar') === true, 'Gênero prefiro_nao_informar aceito');
assert_true(is_valid_gender('invalido') === false, 'Gênero fora da lista rejeitado');

// 6. Revalidação 6 meses (8.12)
$sevenMonthsAgo = (new DateTimeImmutable('-7 months'))->format('Y-m-d H:i:s');
$oneMonthAgo    = (new DateTimeImmutable('-1 month'))->format('Y-m-d H:i:s');
assert_true(lead_needs_revalidation($sevenMonthsAgo, $sevenMonthsAgo) === true, 'Lead > 6 meses precisa revalidação');
assert_true(lead_needs_revalidation(null, $oneMonthAgo) === false, 'Lead < 6 meses não precisa revalidação');

// 7. Utilitários de tema/location
assert_true(validar_hex('#ff6b00') === '#ff6b00', 'validar_hex aceita HEX válido');
assert_true(validar_hex('red', '#6C63FF') === '#6C63FF', 'validar_hex rejeita valor inválido');
assert_true(validar_location_tipo('academia') === 'academia', 'validar_location_tipo aceita enum válido');
assert_true(validar_location_tipo('outro') === 'restaurante', 'validar_location_tipo usa fallback seguro');

echo "Sprint 8 unit tests: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
