<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Shared\Domain\RandomIntegerSourceInterface;

/**
 * Источник «случайных» чисел для тестов: всегда возвращает заданное число, зажатое в границы.
 */
final class FixedRandom implements RandomIntegerSourceInterface
{
    /**
     * @param int $value Желаемое число; будет приведено к границам запроса
     */
    public function __construct(private readonly int $value)
    {
    }

    /**
     * Возвращает заданное число в пределах границ.
     *
     * @param int $min Нижняя граница
     * @param int $max Верхняя граница
     * @return int Число от $min до $max
     */
    #[\Override]
    public function between(int $min, int $max): int
    {
        return max($min, min($max, $this->value));
    }
}
