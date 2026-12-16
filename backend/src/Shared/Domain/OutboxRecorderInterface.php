<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Запись исходящих событий. Обработчики зависят от этого интерфейса и не знают,
 * как именно событие доедет до Kafka.
 */
interface OutboxRecorderInterface
{
    /**
     * Записывает событие в той же транзакции, что и основные данные.
     *
     * @param OutboxEvent $event Событие к публикации
     * @return void
     * @throws \LogicException Если вызвано вне открытой транзакции
     */
    public function record(OutboxEvent $event): void;
}
