<?php

declare(strict_types=1);

namespace App\Module\Dashboard\Application;

/**
 * Сколько вакансий отсеяно по одной причине.
 */
final class ReasonCount
{
    /**
     * @param string $reason Имя правила (stop_word, city ...) либо ai_filter для отсева моделью
     * @param int $count Сколько вакансий отсеяно
     */
    public function __construct(
        public readonly string $reason,
        public readonly int $count,
    ) {
    }
}
