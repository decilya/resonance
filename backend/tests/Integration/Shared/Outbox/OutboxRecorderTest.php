<?php

declare(strict_types=1);

namespace Tests\Integration\Shared\Outbox;

use App\Shared\Domain\OutboxEvent;
use App\Shared\Application\Correlation\CorrelationContext;
use App\Shared\Infrastructure\Outbox\OutboxRecorder;
use LogicException;
use Symfony\Component\Uid\Uuid;
use Tests\Integration\IntegrationTestCase;

/**
 * Интеграционные тесты записи исходящих событий.
 *
 * Главное условие надёжной публикации: событие пишется в той же транзакции,
 * что и основные данные, и без открытой транзакции записать его нельзя.
 */
final class OutboxRecorderTest extends IntegrationTestCase
{
    private CorrelationContext $correlation;

    private OutboxRecorder $recorder;

    /**
     * Создаёт записывающего поверх настоящего подключения.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->correlation = new CorrelationContext();
        $this->recorder = new OutboxRecorder($this->connection, $this->correlation);
    }

    /**
     * Событие попадает в таблицу неотправленным, а ключ, сквозной номер и данные — в конверт.
     *
     * @return void
     */
    public function testRecordsUnpublishedEventWithEnvelope(): void
    {
        $vacancyId = Uuid::v7()->toRfc4122();

        $this->recorder->record(new OutboxEvent(
            aggregateType: 'vacancy',
            aggregateId: $vacancyId,
            eventType: 'vacancy.parsed',
            topic: 'vacancy.parsed',
            messageKey: '98765',
            payload: ['hhVacancyId' => '98765'],
        ));

        $row = $this->connection->fetchAssociative(
            'SELECT aggregate_type, event_type, topic, published, attempts, payload FROM outbox_events WHERE aggregate_id = :id',
            ['id' => $vacancyId],
        );
        self::assertIsArray($row);
        self::assertSame('vacancy.parsed', $row['topic']);
        self::assertFalse($row['published']);
        self::assertSame(0, $row['attempts']);
        self::assertIsString($row['payload']);
        // JSONB не сохраняет порядок ключей, поэтому сравниваем без учёта порядка.
        self::assertEquals(
            [
                'messageKey' => '98765',
                'correlationId' => $this->correlation->current(),
                'data' => ['hhVacancyId' => '98765'],
            ],
            json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * Без открытой транзакции событие не записывается: иначе оно могло бы пережить откат данных.
     *
     * @return void
     */
    public function testRefusesToRecordOutsideTransaction(): void
    {
        $this->connection->rollBack();

        $this->expectException(LogicException::class);

        $this->recorder->record(new OutboxEvent('vacancy', Uuid::v7()->toRfc4122(), 'vacancy.parsed', 'vacancy.parsed', '1', []));
    }
}
