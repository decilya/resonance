<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Источник случайных целых чисел. Выделен интерфейсом, чтобы случайные промежутки между откликами
 * можно было проверять тестами с предсказуемыми числами.
 */
interface RandomIntegerSourceInterface
{
    /**
     * Возвращает случайное целое в границах включительно.
     *
     * @param int $min Нижняя граница
     * @param int $max Верхняя граница
     * @return int Число от $min до $max
     */
    public function between(int $min, int $max): int;
}
