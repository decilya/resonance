<?php

declare(strict_types=1);

namespace App\Module\Reply\Domain;

use App\Shared\Domain\RandomIntegerSourceInterface;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Правила распределения откликов во времени (TZ 8.7): случайный промежуток между откликами
 * и ночная пауза с 23:00 до 07:00 по московскому времени.
 */
final class PacingStrategy
{
    /** Начало ночной паузы, час по Москве. */
    private const int NIGHT_STARTS_AT_HOUR = 23;

    /** Конец ночной паузы, час по Москве. */
    private const int NIGHT_ENDS_AT_HOUR = 7;

    /** Часовой пояс, по которому считается ночь: у московского времени нет перехода на летнее. */
    private const string TIMEZONE = 'Europe/Moscow';

    /**
     * @param RandomIntegerSourceInterface $random Источник случайных чисел для промежутка
     */
    public function __construct(private readonly RandomIntegerSourceInterface $random)
    {
    }

    /**
     * Ночь ли сейчас по Москве и включена ли ночная пауза.
     *
     * @param DateTimeImmutable $moment Проверяемый момент (в любом часовом поясе)
     * @param bool $nightPauseEnabled Включена ли ночная пауза в настройках
     * @return bool true, если отправку нужно отложить до утра
     */
    public function isNightPause(DateTimeImmutable $moment, bool $nightPauseEnabled): bool
    {
        if (!$nightPauseEnabled) {
            return false;
        }
        $hourInMoscow = (int) $moment->setTimezone(new DateTimeZone(self::TIMEZONE))->format('G');

        return $hourInMoscow >= self::NIGHT_STARTS_AT_HOUR || $hourInMoscow < self::NIGHT_ENDS_AT_HOUR;
    }

    /**
     * Сколько секунд осталось до ближайших 07:00 по Москве.
     *
     * @param DateTimeImmutable $moment Текущий момент
     * @return int Секунд до утра
     */
    public function secondsUntilMorning(DateTimeImmutable $moment): int
    {
        $moscowMoment = $moment->setTimezone(new DateTimeZone(self::TIMEZONE));
        $morning = $moscowMoment->setTime(self::NIGHT_ENDS_AT_HOUR, 0);
        if ($morning <= $moscowMoment) {
            $morning = $morning->modify('+1 day');
        }

        return $morning->getTimestamp() - $moscowMoment->getTimestamp();
    }

    /**
     * Выбирает случайный промежуток до следующего отклика в границах настроек.
     *
     * @param PacingSettings $settings Настройки промежутка
     * @return int Промежуток, секунд
     */
    public function chooseGapSeconds(PacingSettings $settings): int
    {
        return $this->random->between($settings->minGapSeconds, $settings->maxGapSeconds);
    }
}
