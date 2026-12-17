<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Maintenance;

/**
 * Итог ежедневной очистки: сколько строк удалено.
 */
final class PurgeReport
{
    /**
     * @param int $outboxEvents Удалено опубликованных исходящих событий
     * @param int $logEntries Удалено записей журнала действий
     */
    public function __construct(
        public readonly int $outboxEvents,
        public readonly int $logEntries,
    ) {
    }
}
