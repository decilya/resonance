<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Outbox;

/**
 * Исходящее событие, захваченное отправителем: всё нужное для отправки в Kafka.
 */
final readonly class ClaimedOutboxEvent
{
    /**
     * @param string $id UUID строки в outbox_events
     * @param string $eventType Тип события
     * @param string $topic Топик Kafka
     * @param string $messageKey Ключ сообщения
     * @param string $correlationId Сквозной номер цепочки (уходит заголовком)
     * @param string $bodyJson Тело сообщения — JSON с данными события
     * @param int $attempts Сколько попыток отправки уже сделано, считая текущую
     */
    public function __construct(
        public string $id,
        public string $eventType,
        public string $topic,
        public string $messageKey,
        public string $correlationId,
        public string $bodyJson,
        public int $attempts,
    ) {
    }
}
