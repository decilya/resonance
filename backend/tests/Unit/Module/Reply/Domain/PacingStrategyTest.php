<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Reply\Domain;

use App\Module\Reply\Domain\PacingSettings;
use App\Module\Reply\Domain\PacingStrategy;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\FixedRandom;

/**
 * Тесты распределения откликов во времени (TZ 8.7): ночная пауза по Москве и случайный промежуток.
 */
final class PacingStrategyTest extends TestCase
{
    /**
     * Моменты по московскому времени: [время, ночная пауза включена, ожидается ночь].
     *
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function nightCases(): iterable
    {
        yield '22:59 — ещё день' => ['2026-12-16 22:59:59', true, false];
        yield '23:00 — ночь' => ['2026-12-16 23:00:00', true, true];
        yield '03:00 — ночь' => ['2026-12-17 03:00:00', true, true];
        yield '06:59 — ночь' => ['2026-12-17 06:59:59', true, true];
        yield '07:00 — уже день' => ['2026-12-17 07:00:00', true, false];
        yield '12:00 — день' => ['2026-12-17 12:00:00', true, false];
        yield 'пауза выключена — ночью можно' => ['2026-12-17 03:00:00', false, false];
    }

    /**
     * Ночь определяется по Москве, а не по часовому поясу сервера.
     *
     * @param string $moscowTime Время по Москве
     * @param bool $nightPauseEnabled Включена ли ночная пауза
     * @param bool $expectedNight Ожидается ли ночная пауза
     * @return void
     */
    #[DataProvider('nightCases')]
    public function testNightPauseUsesMoscowTime(string $moscowTime, bool $nightPauseEnabled, bool $expectedNight): void
    {
        $moment = new DateTimeImmutable($moscowTime, new DateTimeZone('Europe/Moscow'));
        // Тот же момент, выраженный в UTC: результат от пояса представления зависеть не должен.
        $momentInUtc = $moment->setTimezone(new DateTimeZone('UTC'));

        $strategy = new PacingStrategy(new FixedRandom(0));

        self::assertSame($expectedNight, $strategy->isNightPause($momentInUtc, $nightPauseEnabled));
    }

    /**
     * До утра отсчитывается до 07:00 по Москве: вечером — до следующих суток, после полуночи — до того же дня.
     *
     * @return void
     */
    public function testSecondsUntilMorning(): void
    {
        $strategy = new PacingStrategy(new FixedRandom(0));
        $moscow = new DateTimeZone('Europe/Moscow');

        self::assertSame(7 * 3600 + 1800, $strategy->secondsUntilMorning(new DateTimeImmutable('2026-12-16 23:30:00', $moscow)));
        self::assertSame(5 * 3600, $strategy->secondsUntilMorning(new DateTimeImmutable('2026-12-17 02:00:00', $moscow)));
    }

    /**
     * Промежуток выбирается источником случайных чисел внутри заданных границ.
     *
     * @return void
     */
    public function testGapIsChosenWithinBounds(): void
    {
        $settings = new PacingSettings(30, 180, true);

        self::assertSame(30, (new PacingStrategy(new FixedRandom(0)))->chooseGapSeconds($settings));
        self::assertSame(180, (new PacingStrategy(new FixedRandom(PHP_INT_MAX)))->chooseGapSeconds($settings));
    }

    /**
     * Границы промежутка из настроек: не меньше 10 и не больше 600 секунд, минимум не больше максимума.
     *
     * @return void
     */
    public function testSettingsBoundsAreValidated(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PacingSettings(5, 180, true);
    }

    /**
     * Минимум выше максимума отвергается.
     *
     * @return void
     */
    public function testMinAboveMaxRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PacingSettings(200, 100, true);
    }
}
