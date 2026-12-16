<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Одна страница выдачи поиска: номера вакансий и общее число страниц.
 */
final class VacancySearchPage
{
    /**
     * @param list<string> $hhVacancyIds Номера вакансий на hh.ru в порядке выдачи
     * @param int $totalPages Сколько всего страниц у этого поиска
     */
    public function __construct(
        public readonly array $hhVacancyIds,
        public readonly int $totalPages,
    ) {
    }
}
