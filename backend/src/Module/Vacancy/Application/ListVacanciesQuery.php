<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Запрос страницы списка вакансий.
 */
final class ListVacanciesQuery
{
    /**
     * @param string $userId UUID владельца
     * @param VacancyListFilter $filter Фильтр списка
     * @param int $page Номер страницы с 1
     * @param int $perPage Размер страницы
     */
    public function __construct(
        public readonly string $userId,
        public readonly VacancyListFilter $filter,
        public readonly int $page,
        public readonly int $perPage,
    ) {
    }
}
