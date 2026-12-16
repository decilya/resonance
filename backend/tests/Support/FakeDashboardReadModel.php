<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Dashboard\Application\DailyCount;
use App\Module\Dashboard\Application\DashboardReadModelInterface;
use App\Module\Dashboard\Application\ReasonCount;
use DateTimeImmutable;

/**
 * Модель чтения сводки для тестов: заготовленные числа и запоминание границ запросов.
 */
final class FakeDashboardReadModel implements DashboardReadModelInterface
{
    public int $sentInPeriod = 0;

    public int $invitationsInPeriod = 0;

    public int $hardRejectedInPeriod = 0;

    public int $aiRejectedInPeriod = 0;

    public int $sentInLast24Hours = 0;

    public int $totalSent = 0;

    public int $totalInvitations = 0;

    /** @var list<DailyCount> */
    public array $sentByDay = [];

    /** @var list<DailyCount> */
    public array $invitationsByDay = [];

    /** @var list<ReasonCount> */
    public array $rejectionReasons = [];

    /** @var list<array{DateTimeImmutable, DateTimeImmutable}> Границы запросов «за период» */
    public array $requestedPeriods = [];

    /**
     * Отправлено за период.
     *
     * @param string $userId Владелец
     * @param DateTimeImmutable $from Начало
     * @param DateTimeImmutable $to Конец
     * @return int Число
     */
    #[\Override]
    public function countSent(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        $this->requestedPeriods[] = [$from, $to];

        return $this->sentInPeriod;
    }

    /**
     * Приглашений за период.
     *
     * @param string $userId Владелец
     * @param DateTimeImmutable $from Начало
     * @param DateTimeImmutable $to Конец
     * @return int Число
     */
    #[\Override]
    public function countInvitations(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        return $this->invitationsInPeriod;
    }

    /**
     * Отсеяно правилами за период.
     *
     * @param string $userId Владелец
     * @param DateTimeImmutable $from Начало
     * @param DateTimeImmutable $to Конец
     * @return int Число
     */
    #[\Override]
    public function countRejectedByRules(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        return $this->hardRejectedInPeriod;
    }

    /**
     * Отсеяно моделью за период.
     *
     * @param string $userId Владелец
     * @param DateTimeImmutable $from Начало
     * @param DateTimeImmutable $to Конец
     * @return int Число
     */
    #[\Override]
    public function countRejectedByModel(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        return $this->aiRejectedInPeriod;
    }

    /**
     * Отправлено за последние 24 часа.
     *
     * @param string $userId Владелец
     * @param DateTimeImmutable $since С какого момента
     * @return int Число
     */
    #[\Override]
    public function countSentSince(string $userId, DateTimeImmutable $since): int
    {
        return $this->sentInLast24Hours;
    }

    /**
     * Всего отправлено.
     *
     * @param string $userId Владелец
     * @return int Число
     */
    #[\Override]
    public function countTotalSent(string $userId): int
    {
        return $this->totalSent;
    }

    /**
     * Всего откликов с приглашением.
     *
     * @param string $userId Владелец
     * @return int Число
     */
    #[\Override]
    public function countTotalInvitations(string $userId): int
    {
        return $this->totalInvitations;
    }

    /**
     * Отправки по дням.
     *
     * @param string $userId Владелец
     * @param DateTimeImmutable $from Начало
     * @param DateTimeImmutable $to Конец
     * @return list<DailyCount> Числа по дням
     */
    #[\Override]
    public function sentPerDay(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return $this->sentByDay;
    }

    /**
     * Приглашения по дням.
     *
     * @param string $userId Владелец
     * @param DateTimeImmutable $from Начало
     * @param DateTimeImmutable $to Конец
     * @return list<DailyCount> Числа по дням
     */
    #[\Override]
    public function invitationsPerDay(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return $this->invitationsByDay;
    }

    /**
     * Причины отсева.
     *
     * @param string $userId Владелец
     * @param DateTimeImmutable $from Начало
     * @param DateTimeImmutable $to Конец
     * @return list<ReasonCount> Причины с количеством
     */
    #[\Override]
    public function rejectionReasonCounts(string $userId, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return $this->rejectionReasons;
    }
}
