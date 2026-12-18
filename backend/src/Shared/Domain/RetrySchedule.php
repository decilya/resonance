<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use LogicException;

/**
 * Расписание повторных попыток после временной неудачи (TZ 5.4): первая пауза 30 секунд,
 * вторая — 5 минут, к каждой добавляется случайные 0–5 секунд, чтобы сообщения не просыпались одновременно.
 * После второй неудачной повторной попытки (третьей неудачи подряд) повторов больше нет:
 * сообщение уходит в очередь необработанных.
 */
final class RetrySchedule
{
    /** Паузы перед повторами, секунд: по порядку неудач. */
    private const array BASE_DELAYS_SECONDS = [30, 300];

    /** Наибольший случайный добавок к паузе, секунд. */
    private const int MAX_JITTER_SECONDS = 5;

    /**
     * @param RandomIntegerSourceInterface $random Источник случайных чисел для разброса
     */
    public function __construct(private readonly RandomIntegerSourceInterface $random)
    {
    }

    /**
     * Остались ли повторы после очередной неудачи.
     *
     * @param int $failedAttempts Сколько попыток уже закончилось неудачей (считая последнюю), от 1
     * @return bool true, если нужно повторить; false — повторы исчерпаны
     */
    public function hasRetryLeft(int $failedAttempts): bool
    {
        return $failedAttempts >= 1 && $failedAttempts <= count(self::BASE_DELAYS_SECONDS);
    }

    /**
     * Пауза перед следующей попыткой.
     *
     * @param int $failedAttempts Сколько попыток уже закончилось неудачей, от 1
     * @return int Пауза в секундах с разбросом
     * @throws LogicException Если повторы исчерпаны
     */
    public function delayAfterFailure(int $failedAttempts): int
    {
        if (!$this->hasRetryLeft($failedAttempts)) {
            throw new LogicException('Повторы исчерпаны: сообщение нужно отправить в очередь необработанных');
        }

        return self::BASE_DELAYS_SECONDS[$failedAttempts - 1] + $this->random->between(0, self::MAX_JITTER_SECONDS);
    }
}
