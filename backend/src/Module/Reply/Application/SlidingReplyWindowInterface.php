<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

use DateTimeImmutable;

/**
 * Скользящее окно за последние 24 часа для суточного предела откликов (TZ 8.7.3).
 */
interface SlidingReplyWindowInterface
{
    /**
     * Атомарно проверяет предел и занимает место: два процесса не могут проскочить предел одновременно.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $now Текущий момент
     * @return ReplyWindowReservation Место занято либо отказ со временем ожидания
     */
    public function reserve(string $userId, DateTimeImmutable $now): ReplyWindowReservation;

    /**
     * Возвращает занятое место (отклик не ушёл).
     *
     * @param string $userId UUID владельца
     * @param string $reservationId Номер резервации
     * @return void
     */
    public function release(string $userId, string $reservationId): void;
}
