<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

use App\Module\Reply\Domain\PacingSettings;
use App\Module\Reply\Domain\PacingStrategy;
use App\Module\Reply\Domain\ReplyToSend;
use App\Shared\Domain\SendingPauseInterface;
use DateTimeImmutable;

/**
 * Проверки до обращения к hh.ru, которые не требуют ни окна предела, ни данных входа: не стоит ли отправка на паузе,
 * не рано ли по расписанию откликов, не ночь ли (TZ 8.7). Порядок важен: пауза важнее расписания, расписание — ночи.
 */
final readonly class ReplySendingGate
{
    /** Через сколько секунд вернуться к отклику, пока отправка на паузе (ждём переподключения). */
    private const int PAUSED_RECHECK_SECONDS = 300;

    /**
     * @param SendingPauseInterface $sendingPause Общая пауза отправки
     * @param PacingStrategy $pacing Ночная пауза и случайный промежуток
     */
    public function __construct(
        private SendingPauseInterface $sendingPause,
        private PacingStrategy $pacing,
    ) {
    }

    /**
     * Решает, нужно ли отложить отправку отклика.
     *
     * @param ReplyToSend $reply Отклик
     * @param PacingSettings $pacingSettings Настройки распределения откликов во времени
     * @param DateTimeImmutable $now Текущий момент
     * @return SendPostponement Отложить (с причиной и сроком) либо продолжать
     */
    public function postponementFor(ReplyToSend $reply, PacingSettings $pacingSettings, DateTimeImmutable $now): SendPostponement
    {
        if ($this->sendingPause->isPaused()) {
            return SendPostponement::until(self::PAUSED_RECHECK_SECONDS, 'Отправка на паузе');
        }
        if ($reply->availableAt > $now) {
            return SendPostponement::until($reply->availableAt->getTimestamp() - $now->getTimestamp(), 'Промежуток между откликами');
        }
        if ($this->pacing->isNightPause($now, $pacingSettings->nightPauseEnabled)) {
            return SendPostponement::until($this->pacing->secondsUntilMorning($now), 'Ночная пауза');
        }

        return SendPostponement::notNeeded();
    }
}
