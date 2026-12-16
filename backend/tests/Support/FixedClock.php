<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Shared\Domain\ClockInterface;
use DateTimeImmutable;

/**
 * Часы для тестов: показывают заранее заданный момент, пока его не переведут вручную.
 */
final class FixedClock implements ClockInterface
{
    /**
     * @param DateTimeImmutable $currentMoment Момент, который покажут часы
     */
    public function __construct(private DateTimeImmutable $currentMoment)
    {
    }

    /**
     * Возвращает заданный момент.
     *
     * @return DateTimeImmutable Текущий момент часов
     */
    #[\Override]
    public function now(): DateTimeImmutable
    {
        return $this->currentMoment;
    }

    /**
     * Переводит часы на новый момент.
     *
     * @param DateTimeImmutable $newMoment Новый момент
     * @return void
     */
    public function travelTo(DateTimeImmutable $newMoment): void
    {
        $this->currentMoment = $newMoment;
    }
}
