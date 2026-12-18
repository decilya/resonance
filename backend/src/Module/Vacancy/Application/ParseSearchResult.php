<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Итог цикла поиска по одной фразе: сколько вакансий найдено и сколько из них новые.
 */
final readonly class ParseSearchResult
{
    /**
     * @param int $foundCount Сколько вакансий вернула выдача
     * @param int $newCount Сколько из них раньше не встречалось и сохранено
     */
    public function __construct(
        public int $foundCount,
        public int $newCount,
    ) {
    }
}
