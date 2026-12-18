<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Результат синхронизации резюме.
 */
final class SyncResumesResult
{
    /**
     * @param SyncResumesStatus $status Итог
     * @param int $syncedCount Сколько резюме получено с hh.ru (0, если итог не «обновлены»)
     */
    public function __construct(
        public readonly SyncResumesStatus $status,
        public readonly int $syncedCount = 0,
    ) {
    }
}
