<?php
/**
 * config/crypto.php
 * Helper de criptografia em repouso (AES-256-GCM) e hash/mascaramento de CPF.
 */

require_once __DIR__ . '/env.php';

const CRYPTO_CIPHER = 'aes-256-gcm';
const CRYPTO_IV_LENGTH = 12;
const CRYPTO_TAG_LENGTH = 16;
const CRYPTO_PREFIX = 'v1:';

/**
 * Obtém e valida a chave de criptografia de 32 bytes (base64) via APP_ENCRYPTION_KEY.
 * Falha fechado se ausente ou inválida.
 */
function get_encryption_key(): string
{
    $raw = trim((string) getenv('APP_ENCRYPTION_KEY'));
    if ($raw === '') {
        throw new RuntimeException('Chave de criptografia não configurada.');
    }

    $decoded = base64_decode($raw, true);
    if ($decoded === false || strlen($decoded) !== 32) {
        throw new RuntimeException('Chave de criptografia inválida.');
    }

    return $decoded;
}

/**
 * Criptografa um valor usando AES-256-GCM com IV aleatório por registro.
 */
function encrypt_value(string $plaintext): string
{
    $key = get_encryption_key();
    $iv  = random_bytes(CRYPTO_IV_LENGTH);
    $tag = '';

    $ciphertext = openssl_encrypt(
        $plaintext,
        CRYPTO_CIPHER,
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
        '',
        CRYPTO_TAG_LENGTH
    );

    if ($ciphertext === false || strlen($tag) !== CRYPTO_TAG_LENGTH) {
        throw new RuntimeException('Falha ao criptografar valor.');
    }

    return CRYPTO_PREFIX . base64_encode($iv . $tag . $ciphertext);
}

/**
 * Descriptografa um valor gerado por encrypt_value().
 * Retorna null para entrada vazia ou payload inválido/adulterado.
 */
function decrypt_value(?string $payload): ?string
{
    $key = get_encryption_key();

    if ($payload === null || $payload === '') {
        return null;
    }

    if (strpos($payload, CRYPTO_PREFIX) !== 0) {
        return null;
    }

    $encoded = substr($payload, strlen(CRYPTO_PREFIX));
    $binary  = base64_decode($encoded, true);
    if ($binary === false || strlen($binary) <= (CRYPTO_IV_LENGTH + CRYPTO_TAG_LENGTH)) {
        return null;
    }

    $iv         = substr($binary, 0, CRYPTO_IV_LENGTH);
    $tag        = substr($binary, CRYPTO_IV_LENGTH, CRYPTO_TAG_LENGTH);
    $ciphertext = substr($binary, CRYPTO_IV_LENGTH + CRYPTO_TAG_LENGTH);

    $plaintext = openssl_decrypt(
        $ciphertext,
        CRYPTO_CIPHER,
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    return $plaintext === false ? null : $plaintext;
}

/**
 * Remove qualquer caractere não numérico do CPF.
 */
function normalize_cpf(string $cpf): string
{
    return preg_replace('/\D/', '', $cpf) ?? '';
}

/**
 * Calcula SHA-256 do CPF normalizado (somente números) para lookup seguro.
 */
function hash_cpf(string $cpf): string
{
    return hash('sha256', normalize_cpf($cpf));
}

/**
 * Extrai os 4 últimos dígitos do CPF normalizado.
 */
function cpf_last4(string $cpf): string
{
    $digits = normalize_cpf($cpf);
    return strlen($digits) >= 4 ? substr($digits, -4) : $digits;
}

/**
 * Retorna CPF mascarado no formato ***.***.***-XX.
 */
function mask_cpf(?string $last4): string
{
    $clean = preg_replace('/\D/', '', (string) $last4) ?? '';
    if (strlen($clean) === 4) {
        return '***.***.***-' . $clean;
    }
    if (strlen($clean) >= 2) {
        return '***.***.***-' . substr($clean, -2);
    }
    return '***.***.***-**';
}
