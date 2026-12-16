<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Отставание публикации исходящих событий: сколько событий ещё не ушло в Kafka (TZ 5.5).
 */
interface OutboxBacklogInterface
{
    /**
     * Считает неотправленные исходящие события, включая припаркованные.
     *
     * @return int Число неотправленных строк
     */
    public function countUnpublished(): int;
}
