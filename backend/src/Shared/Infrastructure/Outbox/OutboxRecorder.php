<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Outbox;

use App\Shared\Domain\OutboxEvent;
use App\Shared\Domain\OutboxRecorderInterface;
use App\Shared\Application\Correlation\CorrelationContext;
use Doctrine\DBAL\Connection;
use LogicException;
use Symfony\Component\Uid\Uuid;

/**
 * Записывает исходящее событие в таблицу outbox_events.
 *
 * Запись возможна только внутри открытой транзакции: тогда событие и основные данные
 * фиксируются или откатываются вместе, и событие не теряется и не уходит «из ниоткуда».
 * В payload кладётся конверт: ключ сообщения, сквозной номер цепочки и данные события,
 * потому что отдельных колонок под них в таблице нет.
 */
final class OutboxRecorder implements OutboxRecorderInterface
{
    /**
     * @param Connection $connection Подключение к базе (то же, что у основной транзакции)
     * @param CorrelationContext $correlation Источник сквозного номера цепочки
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly CorrelationContext $correlation,
    ) {
    }

    /**
     * Вставляет строку неотправленного события.
     *
     * @param OutboxEvent $event Событие к публикации
     * @return void
     * @throws LogicException Если нет открытой транзакции
     * @throws \JsonException Если данные события не кодируются в JSON
     */
    #[\Override]
    public function record(OutboxEvent $event): void
    {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Исходящее событие нужно записывать в транзакции вместе с основными данными');
        }

        $envelope = [
            'messageKey' => $event->messageKey,
            'correlationId' => $this->correlation->current(),
            'data' => $event->payload,
        ];

        $this->connection->executeStatement(
            'INSERT INTO outbox_events (id, aggregate_type, aggregate_id, event_type, topic, payload)
             VALUES (:id, :aggregateType, :aggregateId, :eventType, :topic, CAST(:payload AS jsonb))',
            [
                // UUID v7 растёт со временем: при равных created_at порядок отправки определяет id.
                'id' => Uuid::v7()->toRfc4122(),
                'aggregateType' => $event->aggregateType,
                'aggregateId' => $event->aggregateId,
                'eventType' => $event->eventType,
                'topic' => $event->topic,
                'payload' => json_encode($envelope, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ],
        );
    }
}
