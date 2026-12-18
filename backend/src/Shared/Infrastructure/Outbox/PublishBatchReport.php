<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Outbox;

/**
 * Итог одного прохода отправителя по пачке событий.
 */
final readonly class PublishBatchReport
{
    /**
     * @param int $publishedCount Сколько событий отправлено в Kafka
     * @param int $failedCount Сколько отправок не удалось и будет повторено
     * @param int $parkedCount Сколько событий исчерпали попытки и припаркованы для ручного разбора
     */
    public function __construct(
        public int $publishedCount,
        public int $failedCount,
        public int $parkedCount,
    ) {
    }
}
