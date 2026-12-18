<?php

declare(strict_types=1);

namespace App\Module\Auth\Infrastructure;

use App\Module\Auth\Application\NoPendingLoginException;
use App\Module\Auth\Application\PendingLogin;
use App\Module\Auth\Application\PendingLoginStoreInterface;
use App\Module\Auth\Domain\ContactType;
use App\Module\Auth\Domain\EncryptedSessionBlob;
use App\Module\Auth\Domain\SessionCipherInterface;
use JsonException;
use Redis;

/**
 * Начатые входы в Redis на десять минут. Состояние входа шифруется тем же ключом, что и сессии:
 * в Redis открытых cookies нет. Если за это время ключ сменился, запись не расшифруется и
 * вход придётся начать заново — это допустимо.
 */
final readonly class RedisPendingLoginStore implements PendingLoginStoreInterface
{
    /** Префикс ключей в Redis. */
    public const string KEY_PREFIX = 'hh-login:';

    /** Сколько живёт начатый вход, секунд. */
    private const int TTL_SECONDS = 600;

    /**
     * @param Redis $redis Подключение к Redis
     * @param SessionCipherInterface $cipher Шифратор текущей версии ключа
     */
    public function __construct(
        private Redis $redis,
        private SessionCipherInterface $cipher,
    ) {
    }

    /**
     * Шифрует состояние входа и кладёт запись с ограниченным сроком жизни.
     *
     * @param string $userId UUID владельца
     * @param ContactType $contactType Телефон или почта
     * @param string $contactValue Значение контакта
     * @param string $loginState Состояние входа
     * @return void
     */
    #[\Override]
    public function remember(string $userId, ContactType $contactType, string $contactValue, string $loginState): void
    {
        $blob = $this->cipher->encrypt($loginState);
        $this->redis->set(
            self::KEY_PREFIX . $userId,
            json_encode([
                'ciphertext' => base64_encode($blob->ciphertext),
                'nonce' => base64_encode($blob->nonce),
                'keyVersion' => $blob->keyVersion,
                'contactType' => $contactType->value,
                'contactValue' => $contactValue,
            ], JSON_THROW_ON_ERROR),
            ['EX' => self::TTL_SECONDS],
        );
    }

    /**
     * Читает и расшифровывает начатый вход.
     *
     * @param string $userId UUID владельца
     * @return PendingLogin Начатый вход
     * @throws NoPendingLoginException Если записи нет, она истекла или не расшифровывается
     */
    #[\Override]
    public function recall(string $userId): PendingLogin
    {
        $stored = $this->redis->get(self::KEY_PREFIX . $userId);
        if (!is_string($stored)) {
            throw new NoPendingLoginException('Вход не начат или время ожидания кода истекло');
        }

        try {
            $fields = json_decode($stored, true, 4, JSON_THROW_ON_ERROR);
            if (!is_array($fields) || !is_string($fields['ciphertext'] ?? null) || !is_string($fields['nonce'] ?? null) || !is_int($fields['keyVersion'] ?? null)
                || !is_string($fields['contactType'] ?? null) || !is_string($fields['contactValue'] ?? null)) {
                throw new NoPendingLoginException('Запись начатого входа повреждена');
            }
            $loginState = $this->cipher->decrypt(new EncryptedSessionBlob(
                $this->decodeBase64($fields['ciphertext']),
                $this->decodeBase64($fields['nonce']),
                $fields['keyVersion'],
            ));
            $contactType = ContactType::from($fields['contactType']);
        } catch (JsonException | SessionDecryptionFailedException | \InvalidArgumentException | \ValueError) {
            throw new NoPendingLoginException('Запись начатого входа не удалось прочитать');
        }

        return new PendingLogin($contactType, $fields['contactValue'], $loginState);
    }

    /**
     * Удаляет запись начатого входа.
     *
     * @param string $userId UUID владельца
     * @return void
     */
    #[\Override]
    public function forget(string $userId): void
    {
        $this->redis->del(self::KEY_PREFIX . $userId);
    }

    /**
     * Декодирует base64 строго.
     *
     * @param string $encoded Строка в base64
     * @return string Исходные байты
     * @throws \InvalidArgumentException Если строка не base64
     */
    private function decodeBase64(string $encoded): string
    {
        $binaryValue = base64_decode($encoded, true);

        if ($binaryValue === false) {
            throw new \InvalidArgumentException('Запись начатого входа содержит не base64');
        }

        return $binaryValue;
    }
}
