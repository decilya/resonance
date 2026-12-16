<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Событие, которое нужно надёжно опубликовать в Kafka после фиксации транзакции.
 *
 * Неизменяемое описание «что случилось и куда отправить». Записывается в таблицу
 * исходящих событий в той же транзакции, что и основные данные.
 */
final class OutboxEvent
{
    /**
     * @param string $aggregateType Тип сущности-источника: "vacancy", "reply", ...
     * @param string $aggregateId UUID сущности-источника
     * @param string $eventType Тип события, например "vacancy.parsed"
     * @param string $topic Топик Kafka, куда уйдёт событие
     * @param string $messageKey Ключ сообщения (определяет раздел и порядок), например номер вакансии на hh.ru
     * @param array<string, mixed> $payload Данные события — тело сообщения
     */
    public function __construct(
        public readonly string $aggregateType,
        public readonly string $aggregateId,
        public readonly string $eventType,
        public readonly string $topic,
        public readonly string $messageKey,
        public readonly array $payload,
    ) {
    }
}
