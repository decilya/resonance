<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Agent\Domain;

use App\Module\Agent\Domain\DailySchedule;
use App\Module\Agent\Domain\IntervalSchedule;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/**
 * Тесты расписаний планировщика: «раз в N секунд» и «раз в сутки в заданное время по часовому поясу».
 */
final class ScheduleTest extends TestCase
{
    /**
     * Задача без прошлого запуска наступает сразу.
     *
     * @return void
     */
    public function testIntervalIsDueWhenNeverRun(): void
    {
        self::assertTrue((new IntervalSchedule(300))->isDue(new DateTimeImmutable('2026-12-16 10:00:00'), null));
    }

    /**
     * До конца интервала задача не наступает, по его истечении — наступает.
     *
     * @return void
     */
    public function testIntervalIsDueOnlyAfterItElapsed(): void
    {
        $schedule = new IntervalSchedule(300);
        $lastRunAt = new DateTimeImmutable('2026-12-16 10:00:00');

        self::assertFalse($schedule->isDue(new DateTimeImmutable('2026-12-16 10:04:59'), $lastRunAt));
        self::assertTrue($schedule->isDue(new DateTimeImmutable('2026-12-16 10:05:00'), $lastRunAt));
    }

    /**
     * Суточная задача до своего часа не наступает, даже если ещё не запускалась.
     *
     * @return void
     */
    public function testDailyIsNotDueBeforeItsHour(): void
    {
        $schedule = $this->moscowFourAm();

        self::assertFalse($schedule->isDue(new DateTimeImmutable('2026-12-16 03:59:00', new DateTimeZone('Europe/Moscow')), null));
    }

    /**
     * После своего часа суточная задача наступает, если сегодня ещё не запускалась.
     *
     * @return void
     */
    public function testDailyIsDueAfterItsHourWhenNotRunToday(): void
    {
        $schedule = $this->moscowFourAm();
        $yesterdayRun = new DateTimeImmutable('2026-12-15 04:00:10', new DateTimeZone('Europe/Moscow'));

        self::assertTrue($schedule->isDue(new DateTimeImmutable('2026-12-16 04:00:00', new DateTimeZone('Europe/Moscow')), $yesterdayRun));
        self::assertTrue($schedule->isDue(new DateTimeImmutable('2026-12-16 15:00:00', new DateTimeZone('Europe/Moscow')), null));
    }

    /**
     * Запущенная сегодня суточная задача до завтра не повторяется; пояс сравнения — заданный, а не пояс переданных моментов.
     *
     * @return void
     */
    public function testDailyDoesNotRepeatWithinTheSameMoscowDay(): void
    {
        $schedule = $this->moscowFourAm();
        // 01:30 UTC = 04:30 по Москве: сегодняшний час (04:00 по Москве) уже прошёл и запуск уже был.
        $todayRun = new DateTimeImmutable('2026-12-16 01:10:00', new DateTimeZone('UTC'));

        self::assertFalse($schedule->isDue(new DateTimeImmutable('2026-12-16 11:00:00', new DateTimeZone('UTC')), $todayRun));
        self::assertTrue($schedule->isDue(new DateTimeImmutable('2026-12-17 01:05:00', new DateTimeZone('UTC')), $todayRun));
    }

    /**
     * Расписание «04:00 по Москве».
     *
     * @return DailySchedule Расписание
     */
    private function moscowFourAm(): DailySchedule
    {
        return new DailySchedule(4, 0, new DateTimeZone('Europe/Moscow'));
    }
}
