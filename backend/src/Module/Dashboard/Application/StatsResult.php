<?php

declare(strict_types=1);

namespace App\Module\Dashboard\Application;

/**
 * Показатели главной страницы: за сегодня и общие (TZ 8.9.1–8.9.2).
 */
final class StatsResult
{
    /**
     * @param int $sentToday Отправлено сегодня
     * @param int $rejectedByRulesToday Отсеяно простыми правилами сегодня
     * @param int $rejectedByModelToday Отсеяно моделью сегодня
     * @param int $invitationsToday Приглашений сегодня
     * @param int $remainingToLimit Сколько откликов осталось до суточного предела (окно 24 часа)
     * @param int $totalSent Всего отправлено
     * @param int $totalInvitations Всего приглашений
     * @param float $invitationRatePercent Доля приглашений среди отправленных, процентов с одним знаком
     */
    public function __construct(
        public readonly int $sentToday,
        public readonly int $rejectedByRulesToday,
        public readonly int $rejectedByModelToday,
        public readonly int $invitationsToday,
        public readonly int $remainingToLimit,
        public readonly int $totalSent,
        public readonly int $totalInvitations,
        public readonly float $invitationRatePercent,
    ) {
    }
}
