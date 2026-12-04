<?php

declare(strict_types=1);

namespace App\Module\Auth\Infrastructure;

use App\Module\Auth\Domain\EncryptedSessionBlob;
use App\Module\Auth\Domain\HhSession;
use App\Module\Auth\Domain\HhSessionRepositoryInterface;
use App\Module\Auth\Infrastructure\Persistence\Entity\HhSessionRecord;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Хранилище сессий поверх Doctrine. Превращает записи в доменные объекты.
 */
final class DoctrineHhSessionRepository implements HhSessionRepositoryInterface
{
    private EntityManagerInterface $em;

    public function __construct(EntityManagerInterface $em)
    {
        $this->em = $em;
    }

    /** @return list<HhSession> */
    public function findAll(): array
    {
        $records = $this->em->getRepository(HhSessionRecord::class)->findAll();
        $sessions = [];
        foreach ($records as $record) {
            $sessions[] = $this->toDomain($record);
        }

        return $sessions;
    }

    public function save(HhSession $session): void
    {
        $record = $this->em->getRepository(HhSessionRecord::class)->find($session->id);
        if ($record === null) {
            $record = new HhSessionRecord();
            $record->id = $session->id;
            $record->userId = $session->userId;
        }
        $record->encryptedCookies = $session->blob->ciphertext;
        $record->nonce = $session->blob->nonce;
        $record->keyVersion = $session->blob->keyVersion;
        $record->contactType = $session->contactType;
        $record->contactValue = $session->contactValue;
        $record->lastUsedAt = new \DateTimeImmutable();

        $this->em->persist($record);
        $this->em->flush();
    }

    /**
     * Превращает запись в доменную сессию. Бинарные поля драйвер может
     * вернуть ресурсом — читаем поток, не мутируя запись.
     */
    private function toDomain(HhSessionRecord $record): HhSession
    {
        $ciphertext = is_resource($record->encryptedCookies)
            ? (string) stream_get_contents($record->encryptedCookies)
            : $record->encryptedCookies;
        $nonce = is_resource($record->nonce)
            ? (string) stream_get_contents($record->nonce)
            : $record->nonce;

        return HhSession::restore(
            $record->id,
            $record->userId,
            new EncryptedSessionBlob($ciphertext, $nonce, $record->keyVersion),
            $record->contactType,
            $record->contactValue
        );
    }
}
