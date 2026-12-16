<?php

declare(strict_types=1);

namespace App\Module\Auth\Domain;

/**
 * Граница шифрования сессий hh.ru. Домен не знает, чем именно шифруем;
 * реализации взаимозаменяемы.
 */
interface SessionCipherInterface
{
    /**
     * Шифрует открытый текст и возвращает блоб с версией ключа.
     *
     * @param string $plaintext Исходные данные (cookies и метаданные сессии)
     * @return EncryptedSessionBlob Зашифрованный блоб с nonce и версией ключа
     */
    public function encrypt(string $plaintext): EncryptedSessionBlob;

    /**
     * Расшифровывает блоб.
     *
     * @param EncryptedSessionBlob $blob Зашифрованный блоб
     * @return string Исходные данные
     * @throws \RuntimeException Если данные повреждены или блоб зашифрован другим ключом
     */
    public function decrypt(EncryptedSessionBlob $blob): string;

    /**
     * Версия ключа, которым шифрует этот шифратор.
     *
     * @return int Номер версии ключа (от 1)
     */
    public function keyVersion(): int;
}
