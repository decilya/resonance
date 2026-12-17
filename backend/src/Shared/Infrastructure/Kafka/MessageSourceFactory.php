<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Kafka;

use App\Shared\Domain\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Создаёт источники сообщений Kafka для группы: адрес брокеров, часы и журнал задаются один раз, здесь.
 * Ею пользуются получатели групп и ручное переигрывание очереди необработанных.
 */
final class MessageSourceFactory
{
    /**
     * @param string $brokers Адреса брокеров через запятую
     * @param ClockInterface $clock Часы для срока отложенных сообщений
     * @param LoggerInterface $logger Журнал
     */
    public function __construct(
        private readonly string $brokers,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Подписывает новый источник на топики группы.
     *
     * @param string $groupId Имя группы получателей
     * @param list<string> $topics Топики
     * @return RdKafkaMessageSource Источник сообщений
     */
    public function create(string $groupId, array $topics): RdKafkaMessageSource
    {
        return new RdKafkaMessageSource($this->brokers, $groupId, $topics, $this->clock, $this->logger);
    }
}
