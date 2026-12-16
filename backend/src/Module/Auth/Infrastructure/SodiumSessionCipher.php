<?php

declare(strict_types=1);

namespace App\Module\Auth\Infrastructure;

use App\Module\Auth\Domain\EncryptedSessionBlob;
use App\Module\Auth\Domain\SessionCipherInterface;
use InvalidArgumentException;

/**
 * Шифрование сессий через libsodium secretbox (XSalsa20-Poly1305, nonce 24 байта).
 *
 * Poly1305 аутентифицирует шифртекст, поэтому любое его изменение
 * обнаруживается при расшифровке.
 */
final class SodiumSessionCipher implements SessionCipherInterface
{
    /** Бинарный ключ в 32 байта, полученный из base64. */
    private readonly string $secretKey;

    /**
     * @param string $base64Key Ключ в base64 (32 байта после декодирования)
     * @param int $keyVersion Версия ключа (от 1), записывается в каждый блоб
     * @throws InvalidArgumentException Если ключ не base64 нужной длины или версия некорректна
     */
    public function __construct(string $base64Key, private readonly int $keyVersion)
    {
        $binaryKey = base64_decode($base64Key, true);
        if ($binaryKey === false || strlen($binaryKey) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new InvalidArgumentException('HH_ENCRYPTION_KEY должен быть base64 от 32 байт');
        }
        if ($keyVersion < 1) {
            throw new InvalidArgumentException('Версия ключа должна быть не меньше 1');
        }
        $this->secretKey = $binaryKey;
    }

    /**
     * Шифрует открытый текст со случайным nonce.
     *
     * @param string $plaintext Исходные данные сессии
     * @return EncryptedSessionBlob Блоб с шифртекстом, nonce и версией ключа
     */
    #[\Override]
    public function encrypt(string $plaintext): EncryptedSessionBlob
    {
        // Nonce обязан быть уникальным для пары (ключ, сообщение), поэтому берём случайный.
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return new EncryptedSessionBlob(
            sodium_crypto_secretbox($plaintext, $nonce, $this->secretKey),
            $nonce,
            $this->keyVersion,
        );
    }

    /**
     * Расшифровывает блоб этим ключом.
     *
     * @param EncryptedSessionBlob $blob Зашифрованный блоб
     * @return string Исходные данные сессии
     * @throws SessionDecryptionFailedException Если данные повреждены или ключ другой
     */
    #[\Override]
    public function decrypt(EncryptedSessionBlob $blob): string
    {
        $plaintext = sodium_crypto_secretbox_open($blob->ciphertext, $blob->nonce, $this->secretKey);
        if ($plaintext === false) {
            throw new SessionDecryptionFailedException('Не удалось расшифровать сессию: повреждённые данные или другой ключ');
        }

        return $plaintext;
    }

    /**
     * Версия ключа этого шифратора.
     *
     * @return int Номер версии ключа
     */
    #[\Override]
    public function keyVersion(): int
    {
        return $this->keyVersion;
    }
}
