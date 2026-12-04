<?php

declare(strict_types=1);

namespace App\Module\Auth\Infrastructure;

use App\Module\Auth\Domain\EncryptedSessionBlob;
use App\Module\Auth\Domain\SessionCipherInterface;
use InvalidArgumentException;

/**
 * Шифрование сессий через sodium secretbox (XSalsa20-Poly1305, nonce 24 байта).
 */
final class SodiumSessionCipher implements SessionCipherInterface
{
    private string $key;
    private int $keyVersion;

    public function __construct(string $key, int $keyVersion)
    {
        $decoded = base64_decode($key, true);
        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new InvalidArgumentException('HH_ENCRYPTION_KEY должен быть base64 от 32 байт');
        }
        if ($keyVersion < 1) {
            throw new InvalidArgumentException('Версия ключа должна быть не меньше 1');
        }
        $this->key = $decoded;
        $this->keyVersion = $keyVersion;
    }

    public function encrypt(string $plaintext): EncryptedSessionBlob
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = sodium_crypto_secretbox($plaintext, $nonce, $this->key);

        return new EncryptedSessionBlob($ciphertext, $nonce, $this->keyVersion);
    }

    public function decrypt(EncryptedSessionBlob $blob): string
    {
        $plaintext = sodium_crypto_secretbox_open($blob->ciphertext, $blob->nonce, $this->key);
        if ($plaintext === false) {
            throw new SessionDecryptionFailedException('Не удалось расшифровать сессию: повреждённые данные или другой ключ');
        }

        return $plaintext;
    }

    public function keyVersion(): int
    {
        return $this->keyVersion;
    }
}
