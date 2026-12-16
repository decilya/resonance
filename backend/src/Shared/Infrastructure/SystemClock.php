<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure;

use App\Shared\Domain\ClockInterface;
use DateTimeImmutable;

/**
 * Настоящие системные часы.
 */
final class SystemClock implements ClockInterface
{
    /**
     * Возвращает текущее системное время.
     *
     * @return DateTimeImmutable Текущий момент
     */
    #[\Override]
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable();
    }
}
