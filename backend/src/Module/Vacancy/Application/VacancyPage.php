<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Страница списка вакансий и общее число подходящих под фильтр.
 */
final class VacancyPage
{
    /**
     * @param list<VacancySummary> $items Вакансии страницы
     * @param int $total Сколько вакансий под фильтром всего
     */
    public function __construct(
        public readonly array $items,
        public readonly int $total,
    ) {
    }
}
