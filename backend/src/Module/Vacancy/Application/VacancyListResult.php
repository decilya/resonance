<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Страница списка с данными для постраничной навигации.
 */
final readonly class VacancyListResult
{
    /**
     * @param list<VacancySummary> $items Вакансии страницы
     * @param int $page Номер страницы
     * @param int $perPage Размер страницы
     * @param int $total Всего вакансий под фильтром
     * @param int $totalPages Всего страниц (не меньше 1)
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
        public int $totalPages,
    ) {
    }
}
