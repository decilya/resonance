<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Запрос страницы списка вакансий.
 */
final readonly class ListVacanciesQuery
{
    /**
     * @param string $userId UUID владельца
     * @param VacancyListFilter $filter Фильтр списка
     * @param int $page Номер страницы с 1
     * @param int $perPage Размер страницы
     */
    public function __construct(
        public string $userId,
        public VacancyListFilter $filter,
        public int $page,
        public int $perPage,
    ) {
    }
}
