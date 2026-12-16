<?php

declare(strict_types=1);

namespace App\Module\Auth\Application;

use App\Module\Auth\Domain\HhSessionRepositoryInterface;
use App\Module\Auth\Domain\LegacyCiphersProviderInterface;
use App\Module\Auth\Domain\SessionCipherInterface;

/**
 * Перешифровывает сессии hh.ru со старых версий ключа на текущую.
 *
 * Нужен при смене HH_ENCRYPTION_KEY: старый ключ переносится в карту legacy-ключей,
 * а все сессии переписываются под новый, после чего старый ключ можно удалить.
 * Операция идемпотентна: сессии, уже зашифрованные текущим ключом, не затрагиваются.
 */
final class RotateEncryptionKeyHandler
{
    /**
     * @param SessionCipherInterface $currentCipher Шифратор актуальной версии ключа
     * @param HhSessionRepositoryInterface $sessions Хранилище сессий
     * @param LegacyCiphersProviderInterface $legacyCiphers Шифраторы прежних версий ключа
     */
    public function __construct(
        private readonly SessionCipherInterface $currentCipher,
        private readonly HhSessionRepositoryInterface $sessions,
        private readonly LegacyCiphersProviderInterface $legacyCiphers,
    ) {
    }

    /**
     * Перешифровывает каждую сессию, чья версия ключа есть среди legacy-ключей.
     *
     * @return int Сколько сессий перешифровано
     */
    public function rotateAll(): int
    {
        $rotatedCount = 0;
        $cipherByVersion = $this->legacyCiphers->all();

        foreach ($this->sessions->findAll() as $session) {
            // Версии нет среди legacy-ключей: сессия уже на текущем ключе
            // (или ключ утерян) — трогать нечем, пропускаем.
            $legacyCipher = $cipherByVersion[$session->blob->keyVersion] ?? null;
            if ($legacyCipher === null) {
                continue;
            }

            $cookiesPayload = $legacyCipher->decrypt($session->blob);
            $this->sessions->save($session->withBlob($this->currentCipher->encrypt($cookiesPayload)));
            ++$rotatedCount;
        }

        return $rotatedCount;
    }
}
