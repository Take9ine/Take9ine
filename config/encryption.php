<?php

declare(strict_types=1);

function appEncryptionKey(): string
{
    $encodedKey = getenv('APP_ENCRYPTION_KEY');

    if ($encodedKey === false || trim($encodedKey) === '') {
        throw new RuntimeException(
            'APP_ENCRYPTION_KEY is required for sensitive data encryption.'
        );
    }

    $key = base64_decode(trim($encodedKey), true);

    if ($key === false || strlen($key) !== 32) {
        throw new RuntimeException(
            'APP_ENCRYPTION_KEY must be a base64-encoded 32-byte key.'
        );
    }

    return $key;
}

function emailLookupHash(string $email): string
{
    return hash_hmac(
        'sha256',
        strtolower(trim($email)),
        appEncryptionKey()
    );
}

function isEncryptedSensitiveValue(string $value): bool
{
    return str_starts_with($value, 'ENC:v1:')
        && preg_match(
            '/^ENC:v1:[A-Za-z0-9+\/]+={0,2}:[A-Za-z0-9+\/]+={0,2}:[A-Za-z0-9+\/]+={0,2}$/',
            $value
        ) === 1;
}

function encryptSensitiveValue(string $value): string
{
    if ($value === '') {
        return '';
    }

    $key = appEncryptionKey();
    $iv = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt(
        $value,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
        '',
        16
    );

    if ($ciphertext === false) {
        throw new RuntimeException('Sensitive data could not be encrypted.');
    }

    return 'ENC:v1:' .
        base64_encode($iv) . ':' .
        base64_encode($tag) . ':' .
        base64_encode($ciphertext);
}

function decryptSensitiveValue(string $value): string
{
    if ($value === '') {
        return '';
    }

    if (!isEncryptedSensitiveValue($value)) {
        throw new RuntimeException('Encrypted sensitive data is malformed.');
    }

    $parts = explode(':', $value);
    $iv = base64_decode($parts[2], true);
    $tag = base64_decode($parts[3], true);
    $ciphertext = base64_decode($parts[4], true);

    if (
        $iv === false ||
        $tag === false ||
        $ciphertext === false ||
        strlen($iv) !== 12 ||
        strlen($tag) !== 16
    ) {
        throw new RuntimeException('Encrypted sensitive data is malformed.');
    }

    $plaintext = openssl_decrypt(
        $ciphertext,
        'aes-256-gcm',
        appEncryptionKey(),
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
        ''
    );

    if ($plaintext === false) {
        throw new RuntimeException('Encrypted sensitive data could not be decrypted.');
    }

    return $plaintext;
}

function encryptNullableSensitiveValue(?string $value): ?string
{
    return $value === null ? null : encryptSensitiveValue($value);
}

function decryptNullableSensitiveValue(?string $value): ?string
{
    return $value === null ? null : decryptSensitiveValue($value);
}
