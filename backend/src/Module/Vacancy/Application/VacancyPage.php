<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Страница списка вакансий и общее число подходящих под фильтр.
 */
final readonly class VacancyPage
{
    /**
     * @param list<VacancySummary> $items Вакансии страницы
     * @param int $total Сколько вакансий под фильтром всего
     */
    public function __construct(
        public array $items,
        public int $total,
    ) {
    }
}
