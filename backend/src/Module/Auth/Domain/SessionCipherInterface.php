<?php

declare(strict_types=1);

namespace App\Module\Auth\Domain;

/**
 * Граница шифрования сессий. Реализации взаимозаменяемы.
 */
interface SessionCipherInterface
{
    /**
     * Шифрует открытый текст и возвращает блоб с версией ключа.
     */
    public function encrypt(string $plaintext): EncryptedSessionBlob;

    /**
     * Расшифровывает блоб. Бросает исключение при повреждении или чужом ключе.
     */
    public function decrypt(EncryptedSessionBlob $blob): string;

    /**
     * Версия текущего ключа шифрования.
     */
    public function keyVersion(): int;
}
