<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Чтение вакансий вместе с оценками владельца для списка и карточки.
 */
interface VacancyReadModelInterface
{
    /**
     * Страница списка вакансий, свежие первыми.
     *
     * @param string $userId UUID владельца (оценки берутся его)
     * @param VacancyListFilter $filter Фильтр списка
     * @param int $page Номер страницы с 1
     * @param int $perPage Размер страницы
     * @return VacancyPage Вакансии страницы и общее число
     */
    public function list(string $userId, VacancyListFilter $filter, int $page, int $perPage): VacancyPage;

    /**
     * Вакансия целиком с оценкой.
     *
     * @param string $userId UUID владельца
     * @param string $vacancyId UUID вакансии
     * @return VacancyDetails Вакансия с оценкой
     * @throws \OutOfBoundsException Если вакансии нет
     */
    public function get(string $userId, string $vacancyId): VacancyDetails;
}
