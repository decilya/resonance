<?php

declare(strict_types=1);

namespace App\Module\Auth\Domain;

use InvalidArgumentException;

/**
 * Зашифрованный блоб сессии: шифртекст, nonce и версия ключа.
 * Неизменяемый объект-значение, проверяет себя при создании.
 */
final class EncryptedSessionBlob
{
    public readonly string $ciphertext;
    public readonly string $nonce;
    public readonly int $keyVersion;

    public function __construct(string $ciphertext, string $nonce, int $keyVersion)
    {
        if ($ciphertext === '') {
            throw new InvalidArgumentException('Шифртекст не может быть пустым');
        }
        if (strlen($nonce) !== SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new InvalidArgumentException('Длина nonce должна быть 24 байта');
        }
        if ($keyVersion < 1) {
            throw new InvalidArgumentException('Версия ключа должна быть не меньше 1');
        }
        $this->ciphertext = $ciphertext;
        $this->nonce = $nonce;
        $this->keyVersion = $keyVersion;
    }
}
