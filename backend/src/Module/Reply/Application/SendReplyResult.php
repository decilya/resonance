<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Итог обработки задания на отправку отклика.
 */
final class SendReplyResult
{
    /**
     * @param SendReplyOutcome $outcome Что произошло
     * @param int $delaySeconds Через сколько секунд вернуться к отклику (для Postponed); иначе 0
     * @param string $detail Пояснение для журнала (причина отсрочки или неудачи)
     */
    public function __construct(
        public readonly SendReplyOutcome $outcome,
        public readonly int $delaySeconds,
        public readonly string $detail,
    ) {
    }
}
