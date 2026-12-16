<?php

declare(strict_types=1);

namespace App\Module\Auth\Infrastructure;

use App\Module\Auth\Domain\EncryptedSessionBlob;
use App\Module\Auth\Domain\HhSession;
use App\Module\Auth\Domain\HhSessionRepositoryInterface;
use App\Module\Auth\Infrastructure\Persistence\Entity\HhSessionRecord;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Хранилище сессий hh.ru поверх Doctrine.
 *
 * Превращает записи БД в доменные объекты и обратно, чтобы Domain
 * не зависел от ORM.
 */
final class DoctrineHhSessionRepository implements HhSessionRepositoryInterface
{
    /**
     * @param EntityManagerInterface $entityManager Менеджер сущностей Doctrine
     */
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * Возвращает все сессии.
     *
     * @return list<HhSession> Сессии hh.ru всех пользователей
     */
    public function findAll(): array
    {
        $sessions = [];
        foreach ($this->entityManager->getRepository(HhSessionRecord::class)->findAll() as $record) {
            $sessions[] = new HhSession(
                $record->id,
                $record->userId,
                new EncryptedSessionBlob($record->encryptedCookies, $record->nonce, $record->keyVersion),
                $record->contactType,
                $record->contactValue,
            );
        }

        return $sessions;
    }

    /**
     * Создаёт запись сессии или обновляет существующую по id.
     *
     * @param HhSession $session Сессия для сохранения
     * @return void
     */
    public function save(HhSession $session): void
    {
        $record = $this->entityManager->find(HhSessionRecord::class, $session->id);
        if ($record === null) {
            // Новая сессия: lastUsedAt выставляется конструктором записи.
            // У существующей его не трогаем — ротация ключа не означает использование сессии.
            $record = new HhSessionRecord();
            $record->id = $session->id;
            $record->userId = $session->userId;
        }
        $record->encryptedCookies = $session->blob->ciphertext;
        $record->nonce = $session->blob->nonce;
        $record->keyVersion = $session->blob->keyVersion;
        $record->contactType = $session->contactType;
        $record->contactValue = $session->contactValue;

        $this->entityManager->persist($record);
        $this->entityManager->flush();
    }
}
