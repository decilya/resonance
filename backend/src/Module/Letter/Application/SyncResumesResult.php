<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Результат синхронизации резюме.
 */
final readonly class SyncResumesResult
{
    /**
     * @param SyncResumesStatus $status Итог
     * @param int $syncedCount Сколько резюме получено с hh.ru (0, если итог не «обновлены»)
     */
    public function __construct(
        public SyncResumesStatus $status,
        public int $syncedCount = 0,
    ) {
    }
}
