<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Отставание публикации исходящих событий: сколько событий ещё не ушло в Kafka (TZ 5.5).
 */
interface OutboxBacklogInterface
{
    /**
     * Считает события, ожидающие отправки (без припаркованных): по ним считается отставание публикации.
     *
     * @return int Число строк в очереди на отправку
     */
    public function countUnpublished(): int;

    /**
     * Считает припаркованные события: исчерпали попытки отправки и ждут ручного разбора.
     *
     * @return int Число припаркованных строк
     */
    public function countParked(): int;
}
