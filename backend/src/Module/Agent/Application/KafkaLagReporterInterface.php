<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

/**
 * Наблюдение за Kafka: отставание групп получателей и размер очередей необработанных.
 */
interface KafkaLagReporterInterface
{
    /**
     * Отставание каждой группы получателей.
     *
     * @return list<ConsumerLag> Отставания по группам
     */
    public function consumerLags(): array;

    /**
     * Размер каждой очереди необработанных.
     *
     * @return list<DeadLetterSize> Размеры очередей
     */
    public function deadLetterSizes(): array;
}
