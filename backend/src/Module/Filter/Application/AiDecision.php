<?php

declare(strict_types=1);

namespace App\Module\Filter\Application;

use InvalidArgumentException;

/**
 * Решение языковой модели по вакансии: подходит ли, насколько и почему.
 */
final class AiDecision
{
    /**
     * @param bool $match true, если вакансия подходит
     * @param int $score Оценка соответствия от 0 до 100
     * @param string $reason Причина решения на русском
     * @throws InvalidArgumentException Если оценка вне диапазона
     */
    public function __construct(
        public readonly bool $match,
        public readonly int $score,
        public readonly string $reason,
    ) {
        if ($score < 0 || $score > 100) {
            throw new InvalidArgumentException('Оценка модели должна быть от 0 до 100');
        }
    }
}
