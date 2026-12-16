<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure;

use App\Shared\Domain\RandomIntegerSourceInterface;

/**
 * Криптографически стойкий источник случайных чисел PHP (random_int).
 */
final class NativeRandom implements RandomIntegerSourceInterface
{
    /**
     * Возвращает случайное целое в границах включительно.
     *
     * @param int $min Нижняя граница
     * @param int $max Верхняя граница
     * @return int Число от $min до $max
     */
    #[\Override]
    public function between(int $min, int $max): int
    {
        return random_int($min, $max);
    }
}
