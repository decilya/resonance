<?php

declare(strict_types=1);

namespace App\Shared\Application\Messaging;

/**
 * Итог обработки сообщения: подтвердить, повторить, отложить или отправить в очередь необработанных.
 */
final class ConsumeOutcome
{
    /**
     * @param ConsumeOutcomeKind $kind Что делать с сообщением
     * @param int $delaySeconds Пауза до повтора или возврата; 0 — взять по расписанию повторов
     * @param string $reason Причина для журнала и заголовков (без секретов)
     */
    private function __construct(
        public readonly ConsumeOutcomeKind $kind,
        public readonly int $delaySeconds,
        public readonly string $reason,
    ) {
    }

    /**
     * Действие выполнено.
     *
     * @return self Итог «готово»
     */
    public static function done(): self
    {
        return new self(ConsumeOutcomeKind::Done, 0, '');
    }

    /**
     * Временная неудача: повторить. Номер попытки растёт, после исчерпания повторов сообщение уходит в очередь необработанных.
     *
     * @param string $reason Причина неудачи
     * @param int $delaySeconds Пауза перед повтором; 0 — по расписанию (30 с, 5 мин)
     * @return self Итог «повторить»
     */
    public static function retry(string $reason, int $delaySeconds = 0): self
    {
        return new self(ConsumeOutcomeKind::Retry, $delaySeconds, $reason);
    }

    /**
     * Отложить без неудачи: вернуться через delaySeconds, номер попытки не растёт.
     *
     * @param string $reason Почему отложено
     * @param int $delaySeconds Пауза, секунд (не меньше 1)
     * @return self Итог «отложить»
     */
    public static function postpone(string $reason, int $delaySeconds): self
    {
        return new self(ConsumeOutcomeKind::Postpone, max(1, $delaySeconds), $reason);
    }

    /**
     * Постоянная неудача: повторять бессмысленно.
     *
     * @param string $reason Причина
     * @return self Итог «в очередь необработанных»
     */
    public static function deadLetter(string $reason): self
    {
        return new self(ConsumeOutcomeKind::DeadLetter, 0, $reason);
    }
}
