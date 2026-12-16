<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resilience;

/**
 * Решение ограничителя частоты: можно ли обращаться сейчас, а если нет — сколько ждать.
 */
final class RateDecision
{
    /**
     * @param bool $granted true, если обращение разрешено
     * @param int $retryAfterSeconds Через сколько секунд повторить, если отказано (0 при разрешении)
     */
    public function __construct(
        public readonly bool $granted,
        public readonly int $retryAfterSeconds,
    ) {
    }
}
