<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Reply\Application\ReplyWindowReservation;
use App\Module\Reply\Application\SlidingReplyWindowInterface;
use DateTimeImmutable;

/**
 * Скользящее окно откликов для тестов: считает резервации, предел задаётся в конструкторе.
 */
final class InMemoryReplyWindow implements SlidingReplyWindowInterface
{
    /** @var list<string> Активные резервации */
    public array $reservations = [];

    /** @var list<string> Освобождённые резервации */
    public array $released = [];

    /**
     * @param int $limit Предел откликов в окне
     * @param int $secondsUntilFree Через сколько секунд освободится место, если предел достигнут
     */
    public function __construct(
        private readonly int $limit = 200,
        private readonly int $secondsUntilFree = 600,
    ) {
    }

    /**
     * Резервирует место, пока предел не достигнут.
     *
     * @param string $userId UUID владельца
     * @param DateTimeImmutable $now Текущий момент
     * @return ReplyWindowReservation Решение
     */
    #[\Override]
    public function reserve(string $userId, DateTimeImmutable $now): ReplyWindowReservation
    {
        if (count($this->reservations) >= $this->limit) {
            return new ReplyWindowReservation(false, '', count($this->reservations), $this->secondsUntilFree);
        }
        $reservationId = 'r' . (count($this->reservations) + count($this->released) + 1);
        $this->reservations[] = $reservationId;

        return new ReplyWindowReservation(true, $reservationId, count($this->reservations), 0);
    }

    /**
     * Освобождает резервацию.
     *
     * @param string $userId UUID владельца
     * @param string $reservationId Резервация
     * @return void
     */
    #[\Override]
    public function release(string $userId, string $reservationId): void
    {
        $this->reservations = array_values(array_diff($this->reservations, [$reservationId]));
        $this->released[] = $reservationId;
    }
}
