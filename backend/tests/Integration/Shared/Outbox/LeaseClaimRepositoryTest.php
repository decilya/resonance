<?php

declare(strict_types=1);

namespace Tests\Integration\Shared\Outbox;

use App\Shared\Domain\OutboxEvent;
use App\Shared\Infrastructure\Logging\CorrelationContext;
use App\Shared\Infrastructure\Maintenance\RetentionRepository;
use App\Shared\Infrastructure\Outbox\LeaseClaimRepository;
use App\Shared\Infrastructure\Outbox\OutboxRecorder;
use Symfony\Component\Uid\Uuid;
use Tests\Integration\IntegrationTestCase;

/**
 * Интеграционные тесты захвата аренды исходящих событий (TZ 5.5, 7.5).
 *
 * Проверяют, что несколько копий отправителя делят пачку без пересечений,
 * а протухшая чужая пометка подхватывается повторно.
 */
final class LeaseClaimRepositoryTest extends IntegrationTestCase
{
    private LeaseClaimRepository $claims;

    private OutboxRecorder $recorder;

    /**
     * Создаёт репозиторий захвата и записывающего поверх настоящей базы.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->claims = new LeaseClaimRepository($this->connection);
        $this->recorder = new OutboxRecorder($this->connection, new CorrelationContext());
        // Чужие неотправленные события рабочей тестовой базы не должны попадать в пачку.
        $this->connection->executeStatement('DELETE FROM outbox_events');
    }

    /**
     * Захват отдаёт не больше лимита, в порядке создания, и увеличивает счётчик попыток.
     *
     * @return void
     */
    public function testClaimsOldestFirstUpToLimitAndCountsAttempt(): void
    {
        $this->recordEvents(3);

        $batch = $this->claims->claimBatch('publisher-a', 2);

        self::assertCount(2, $batch);
        self::assertSame('key-0', $batch[0]->messageKey);
        self::assertSame('key-1', $batch[1]->messageKey);
        self::assertSame(1, $batch[0]->attempts);
    }

    /**
     * Две копии отправителя получают разные события: пересечения нет, пока аренда жива.
     *
     * @return void
     */
    public function testTwoPublishersGetDisjointBatches(): void
    {
        $this->recordEvents(4);

        $firstBatch = $this->claims->claimBatch('publisher-a', 2);
        $secondBatch = $this->claims->claimBatch('publisher-b', 2);

        $firstIds = array_map(static fn ($event) => $event->id, $firstBatch);
        $secondIds = array_map(static fn ($event) => $event->id, $secondBatch);
        self::assertCount(2, $firstBatch);
        self::assertCount(2, $secondBatch);
        self::assertSame([], array_intersect($firstIds, $secondIds));
    }

    /**
     * Протухшая аренда (старше 30 секунд) подхватывается другой копией, попытка засчитывается.
     *
     * @return void
     */
    public function testExpiredLeaseIsReclaimed(): void
    {
        $this->recordEvents(1);
        $firstBatch = $this->claims->claimBatch('publisher-a', 10);
        $this->connection->executeStatement("UPDATE outbox_events SET locked_at = NOW() - INTERVAL '31 seconds'");

        $reclaimed = $this->claims->claimBatch('publisher-b', 10);

        self::assertCount(1, $reclaimed);
        self::assertSame($firstBatch[0]->id, $reclaimed[0]->id);
        self::assertSame(2, $reclaimed[0]->attempts);
    }

    /**
     * Отправленное событие больше не захватывается, даже если аренда протухла.
     *
     * @return void
     */
    public function testPublishedEventIsNotClaimedAgain(): void
    {
        $this->recordEvents(1);
        $claimed = $this->claims->claimBatch('publisher-a', 10);
        $this->claims->markPublished($claimed[0]->id);
        $this->connection->executeStatement("UPDATE outbox_events SET locked_at = NOW() - INTERVAL '31 seconds'");

        self::assertSame([], $this->claims->claimBatch('publisher-b', 10));
    }

    /**
     * Событие, исчерпавшее число попыток, припаркованно: не захватывается и учитывается в отставании.
     *
     * @return void
     */
    public function testEventOutOfAttemptsIsParked(): void
    {
        $this->recordEvents(1);
        $this->connection->executeStatement(
            'UPDATE outbox_events SET attempts = :attempts',
            ['attempts' => LeaseClaimRepository::MAX_ATTEMPTS],
        );

        self::assertSame([], $this->claims->claimBatch('publisher-a', 10));
        // Припаркованное не раздувает отставание публикации, а считается отдельно.
        self::assertSame(0, $this->claims->countUnpublished());
        self::assertSame(1, $this->claims->countParked());
    }

    /**
     * Ручной разбор возвращает припаркованные события в очередь: они снова захватываются с нуля попыток.
     *
     * @return void
     */
    public function testRequeueParkedMakesEventsClaimableAgain(): void
    {
        $this->recordEvents(2);
        $this->connection->executeStatement('UPDATE outbox_events SET attempts = :attempts', ['attempts' => LeaseClaimRepository::MAX_ATTEMPTS]);

        self::assertSame(2, $this->claims->requeueParked());

        self::assertSame(0, $this->claims->countParked());
        $claimed = $this->claims->claimBatch('publisher-a', 10);
        self::assertCount(2, $claimed);
        self::assertSame(1, $claimed[0]->attempts);
    }

    /**
     * Очистка удаляет опубликованные события старше срока и не трогает неотправленные и свежие.
     *
     * @return void
     */
    public function testPurgeRemovesOnlyOldPublishedEvents(): void
    {
        $this->recordEvents(3);
        $this->connection->executeStatement("UPDATE outbox_events SET published = TRUE, created_at = NOW() - INTERVAL '8 days' WHERE payload->>'messageKey' = 'key-0'");
        $this->connection->executeStatement("UPDATE outbox_events SET published = TRUE WHERE payload->>'messageKey' = 'key-1'");
        $this->connection->executeStatement("UPDATE outbox_events SET created_at = NOW() - INTERVAL '30 days' WHERE payload->>'messageKey' = 'key-2'");

        $deleted = (new RetentionRepository($this->connection))->purgePublishedOutbox(7);

        self::assertSame(1, $deleted);
        self::assertSame(2, $this->fetchInteger('SELECT COUNT(*) FROM outbox_events'));
    }

    /**
     * Очистка журнала удаляет старые записи, но хранит пометки плохих писем (набор эталонов).
     *
     * @return void
     */
    public function testAgentLogPurgeKeepsBadLetterMarks(): void
    {
        $userId = $this->insertUser();
        foreach (['search_cycle', 'letter_marked_bad'] as $action) {
            $this->connection->executeStatement(
                "INSERT INTO agent_log (user_id, action, created_at) VALUES (:userId, :action, NOW() - INTERVAL '100 days')",
                ['userId' => $userId, 'action' => $action],
            );
        }

        $deleted = (new RetentionRepository($this->connection))->purgeAgentLog(90);

        self::assertSame(1, $deleted);
        self::assertSame('letter_marked_bad', $this->fetchText("SELECT action FROM agent_log WHERE user_id = '" . $userId . "'"));
    }

    /**
     * Ошибка отправки сохраняется в строке для разбора.
     *
     * @return void
     */
    public function testFailureTextIsStored(): void
    {
        $this->recordEvents(1);
        $claimed = $this->claims->claimBatch('publisher-a', 10);

        $this->claims->markFailed($claimed[0]->id, 'брокер недоступен');

        self::assertSame('брокер недоступен', $this->fetchText('SELECT last_error FROM outbox_events'));
    }

    /**
     * Записывает указанное число событий с ключами key-0, key-1, ...
     *
     * @param int $count Сколько событий записать
     * @return void
     */
    private function recordEvents(int $count): void
    {
        for ($index = 0; $index < $count; ++$index) {
            $this->recorder->record(new OutboxEvent(
                'vacancy',
                Uuid::v7()->toRfc4122(),
                'vacancy.parsed',
                'vacancy.parsed',
                'key-' . $index,
                ['index' => $index],
            ));
            // created_at = NOW() одинаков внутри транзакции; сдвигаем, чтобы порядок был определён.
            $this->connection->executeStatement(
                "UPDATE outbox_events SET created_at = NOW() + (:shift || ' seconds')::interval WHERE payload->>'messageKey' = :key",
                ['shift' => $index, 'key' => 'key-' . $index],
            );
        }
    }
}
