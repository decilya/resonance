<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

/**
 * Сколько сообщений лежит в очереди необработанных.
 */
final class DeadLetterSize
{
    /**
     * @param string $topic Топик очереди необработанных, например dlq.reply.send
     * @param int $count Сообщений в топике
     */
    public function __construct(
        public readonly string $topic,
        public readonly int $count,
    ) {
    }
}
