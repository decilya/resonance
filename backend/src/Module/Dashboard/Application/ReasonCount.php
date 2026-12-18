<?php

declare(strict_types=1);

namespace App\Module\Dashboard\Application;

/**
 * Сколько вакансий отсеяно по одной причине.
 */
final readonly class ReasonCount
{
    /**
     * @param string $reason Имя правила (stop_word, city ...) либо ai_filter для отсева моделью
     * @param int $count Сколько вакансий отсеяно
     */
    public function __construct(
        public string $reason,
        public int $count,
    ) {
    }
}
