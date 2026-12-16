<?php

declare(strict_types=1);

namespace App\Module\Auth\Infrastructure;

use App\Module\Auth\Domain\HhSessionRepositoryInterface;
use App\Module\Auth\Domain\LegacyCiphersProviderInterface;
use App\Module\Auth\Domain\SessionCipherInterface;
use App\Module\Auth\Domain\HhSessionNotFoundException;
use App\Module\Reply\Application\HhSessionStateProviderInterface;
use App\Module\Reply\Application\HhSessionUnavailableException;

/**
 * Отдаёт модулю откликов расшифрованное состояние браузера владельца.
 *
 * Сессия может быть зашифрована как текущим ключом, так и одним из прежних (до ротации),
 * поэтому шифратор выбирается по версии ключа в блобе.
 */
final class DecryptingHhSessionStateProvider implements HhSessionStateProviderInterface
{
    /**
     * @param HhSessionRepositoryInterface $sessions Хранилище сессий
     * @param SessionCipherInterface $currentCipher Шифратор текущей версии ключа
     * @param LegacyCiphersProviderInterface $legacyCiphers Шифраторы прежних версий
     */
    public function __construct(
        private readonly HhSessionRepositoryInterface $sessions,
        private readonly SessionCipherInterface $currentCipher,
        private readonly LegacyCiphersProviderInterface $legacyCiphers,
    ) {
    }

    /**
     * Находит сессию владельца и расшифровывает её подходящим ключом.
     *
     * @param string $userId UUID владельца
     * @return string Состояние браузера (JSON cookies)
     * @throws HhSessionUnavailableException Если сессии нет, ключа нужной версии нет или данные повреждены
     */
    #[\Override]
    public function storageStateFor(string $userId): string
    {
        try {
            $session = $this->sessions->getByUserId($userId);
            $cipher = $session->blob->keyVersion === $this->currentCipher->keyVersion()
                ? $this->currentCipher
                : ($this->legacyCiphers->all()[$session->blob->keyVersion] ?? null);
            if ($cipher === null) {
                throw new SessionDecryptionFailedException(sprintf('Нет ключа версии %d для расшифровки сессии', $session->blob->keyVersion));
            }

            return $cipher->decrypt($session->blob);
        } catch (HhSessionNotFoundException | SessionDecryptionFailedException $failure) {
            // Для модуля откликов важно лишь «входа нет»: причина сохраняется в цепочке исключений.
            throw new HhSessionUnavailableException('Данные входа в hh.ru недоступны', 0, $failure);
        }
    }
}
