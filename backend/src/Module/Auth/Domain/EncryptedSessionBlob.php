<?php

declare(strict_types=1);

namespace App\Module\Auth\Domain;

use InvalidArgumentException;

/**
 * Зашифрованная сессия hh.ru: шифртекст, nonce и версия ключа.
 *
 * Неизменяемый объект-значение. Проверяет себя при создании, поэтому
 * в системе не может появиться блоб, который заведомо нельзя расшифровать.
 */
final class EncryptedSessionBlob
{
    /**
     * @param string $ciphertext Шифртекст (непустой)
     * @param string $nonce Одноразовое число secretbox ровно в 24 байта
     * @param int $keyVersion Версия ключа, которым зашифровано (от 1)
     * @throws InvalidArgumentException Если любое из значений некорректно
     */
    public function __construct(
        public readonly string $ciphertext,
        public readonly string $nonce,
        public readonly int $keyVersion,
    ) {
        if ($ciphertext === '') {
            throw new InvalidArgumentException('Шифртекст не может быть пустым');
        }
        if (strlen($nonce) !== SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new InvalidArgumentException('Длина nonce должна быть 24 байта');
        }
        if ($keyVersion < 1) {
            throw new InvalidArgumentException('Версия ключа должна быть не меньше 1');
        }
    }
}
