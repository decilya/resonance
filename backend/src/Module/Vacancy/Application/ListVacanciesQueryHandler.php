<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Отдаёт страницу списка вакансий с подсчётом числа страниц.
 */
final class ListVacanciesQueryHandler
{
    /**
     * @param VacancyReadModelInterface $readModel Чтение вакансий
     */
    public function __construct(private readonly VacancyReadModelInterface $readModel)
    {
    }

    /**
     * Читает страницу и считает, сколько страниц всего.
     *
     * @param ListVacanciesQuery $query Владелец, фильтр и страница
     * @return VacancyListResult Страница списка
     */
    public function listVacancies(ListVacanciesQuery $query): VacancyListResult
    {
        $page = $this->readModel->list($query->userId, $query->filter, $query->page, $query->perPage);

        return new VacancyListResult(
            $page->items,
            $query->page,
            $query->perPage,
            $page->total,
            max(1, (int) ceil($page->total / $query->perPage)),
        );
    }
}
