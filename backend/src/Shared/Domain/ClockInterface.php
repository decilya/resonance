<?php

declare(strict_types=1);

namespace App\Shared\Domain;

use DateTimeImmutable;

/**
 * Источник текущего времени.
 *
 * Нужен, чтобы код, зависящий от «сейчас» (сердцебиение, окна лимитов, ночная пауза),
 * можно было проверять тестами с зафиксированным временем.
 */
interface ClockInterface
{
    /**
     * Возвращает текущий момент.
     *
     * @return DateTimeImmutable Текущее время
     */
    public function now(): DateTimeImmutable;
}
