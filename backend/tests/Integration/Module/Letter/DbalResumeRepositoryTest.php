<?php

declare(strict_types=1);

namespace Tests\Integration\Module\Letter;

use App\Module\Letter\Application\HhResume;
use App\Module\Letter\Infrastructure\DbalResumeRepository;
use Tests\Integration\IntegrationTestCase;

/**
 * Интеграционные тесты хранилища резюме против настоящего PostgreSQL: синхронизация идемпотентна (уникальный индекс),
 * вписанный владельцем текст не затирается, править можно только своё резюме.
 */
final class DbalResumeRepositoryTest extends IntegrationTestCase
{
    /**
     * Повторная синхронизация обновляет название и не создаёт второй строки; пустой текст с hh.ru не затирает вписанный.
     *
     * @return void
     */
    public function testRepeatedSyncUpdatesInPlaceAndKeepsEditedText(): void
    {
        $userId = $this->insertUser();
        $repository = new DbalResumeRepository($this->connection);

        $repository->saveSynced($userId, [new HhResume('abc123', 'PHP-разработчик', '')]);
        $resumeId = $repository->findAll($userId)[0]->id;
        $repository->update($userId, $resumeId, 'PHP-разработчик', 'Пять лет PHP', true);
        $repository->saveSynced($userId, [new HhResume('abc123', 'Senior PHP', '')]);

        $saved = $repository->findAll($userId);
        self::assertCount(1, $saved);
        self::assertSame($resumeId, $saved[0]->id);
        self::assertSame('abc123', $saved[0]->hhResumeId);
        self::assertSame('Senior PHP', $saved[0]->title);
        self::assertSame('Пять лет PHP', $saved[0]->text);
        self::assertTrue($saved[0]->isActive);
    }

    /**
     * Непустой текст с hh.ru заменяет прежний; одинаковый номер у разных владельцев — разные резюме.
     *
     * @return void
     */
    public function testNonEmptyTextFromHhReplacesAndOwnersAreIndependent(): void
    {
        $userId = $this->insertUser();
        $otherUserId = $this->insertUser();
        $repository = new DbalResumeRepository($this->connection);

        $repository->saveSynced($userId, [new HhResume('abc123', 'PHP', 'старый')]);
        $repository->saveSynced($userId, [new HhResume('abc123', 'PHP', 'новый текст с hh.ru')]);
        $repository->saveSynced($otherUserId, [new HhResume('abc123', 'PHP', '')]);

        self::assertSame('новый текст с hh.ru', $repository->findAll($userId)[0]->text);
        self::assertCount(1, $repository->findAll($otherUserId));
        self::assertSame('', $repository->findAll($otherUserId)[0]->text);
    }

    /**
     * Правка меняет название, текст и участие; чужое резюме не меняется.
     *
     * @return void
     */
    public function testUpdateChangesOnlyOwnResume(): void
    {
        $userId = $this->insertUser();
        $otherUserId = $this->insertUser();
        $repository = new DbalResumeRepository($this->connection);
        $repository->saveSynced($userId, [new HhResume('abc123', 'PHP', '')]);
        $resumeId = $repository->findAll($userId)[0]->id;

        self::assertFalse($repository->update($otherUserId, $resumeId, 'Чужое', 'x', false));
        self::assertTrue($repository->update($userId, $resumeId, 'Backend', 'Текст', false));

        $saved = $repository->findAll($userId)[0];
        self::assertSame(['Backend', 'Текст', false], [$saved->title, $saved->text, $saved->isActive]);
    }
}
