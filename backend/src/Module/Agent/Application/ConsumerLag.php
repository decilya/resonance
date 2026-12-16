<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

/**
 * Отставание группы получателей: сколько сообщений ждёт обработки.
 */
final class ConsumerLag
{
    /**
     * @param string $group Имя группы получателей
     * @param int $lag Сообщений, ещё не обработанных группой
     */
    public function __construct(
        public readonly string $group,
        public readonly int $lag,
    ) {
    }
}
