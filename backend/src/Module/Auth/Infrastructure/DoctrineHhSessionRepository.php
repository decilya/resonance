<?php

declare(strict_types=1);

namespace App\Module\Auth\Infrastructure;

use App\Module\Auth\Domain\EncryptedSessionBlob;
use App\Module\Auth\Domain\HhSession;
use App\Module\Auth\Domain\HhSessionNotFoundException;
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
        return array_map(
            $this->toDomain(...),
            $this->entityManager->getRepository(HhSessionRecord::class)->findAll(),
        );
    }

    /**
     * Возвращает последнюю использованную сессию владельца.
     *
     * @param string $userId UUID владельца
     * @return HhSession Сессия владельца
     * @throws HhSessionNotFoundException Если у владельца нет сессии
     */
    public function getByUserId(string $userId): HhSession
    {
        return $this->findByUserId($userId)
            ?? throw new HhSessionNotFoundException(sprintf('У владельца %s нет подключённой сессии hh.ru', $userId));
    }

    /**
     * Ищет последнюю использованную сессию владельца.
     *
     * @param string $userId UUID владельца
     * @return HhSession|null Сессия либо null
     */
    public function findByUserId(string $userId): ?HhSession
    {
        $record = $this->entityManager->getRepository(HhSessionRecord::class)->findOneBy(['userId' => $userId], ['lastUsedAt' => 'DESC']);

        return $record === null ? null : $this->toDomain($record);
    }

    /**
     * Удаляет все сессии владельца.
     *
     * @param string $userId UUID владельца
     * @return void
     */
    public function deleteByUserId(string $userId): void
    {
        $this->entityManager->createQuery('DELETE FROM ' . HhSessionRecord::class . ' record WHERE record.userId = :userId')
            ->setParameter('userId', $userId)
            ->execute();
        // Загруженные ранее записи этого владельца больше не соответствуют базе.
        $this->entityManager->clear();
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
        $record->expiresAt = $session->expiresAt;

        $this->entityManager->persist($record);
        $this->entityManager->flush();
    }

    /**
     * Превращает запись БД в доменную сессию.
     *
     * @param HhSessionRecord $record Запись таблицы hh_sessions
     * @return HhSession Доменная сессия
     */
    private function toDomain(HhSessionRecord $record): HhSession
    {
        return new HhSession(
            $record->id,
            $record->userId,
            new EncryptedSessionBlob($record->encryptedCookies, $record->nonce, $record->keyVersion),
            $record->contactType,
            $record->contactValue,
            $record->expiresAt,
        );
    }
}
