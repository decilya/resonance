<?php

declare(strict_types=1);

namespace App\Shared\Application\Messaging;

/**
 * Итог переигрывания очереди необработанных.
 */
final readonly class ReplayReport
{
    /**
     * @param int $replayedCount Сколько сообщений возвращено в исходный топик
     * @param int $skippedCount Сколько пропущено: без заголовка исходного топика переигрывать некуда
     */
    public function __construct(
        public int $replayedCount,
        public int $skippedCount,
    ) {
    }
}
