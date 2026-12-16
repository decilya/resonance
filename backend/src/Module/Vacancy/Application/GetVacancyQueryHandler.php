<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Отдаёт вакансию целиком вместе с оценкой владельца.
 */
final class GetVacancyQueryHandler
{
    /**
     * @param VacancyReadModelInterface $readModel Чтение вакансий
     */
    public function __construct(private readonly VacancyReadModelInterface $readModel)
    {
    }

    /**
     * Читает вакансию.
     *
     * @param GetVacancyQuery $query Владелец и вакансия
     * @return VacancyDetails Вакансия с оценкой
     * @throws \OutOfBoundsException Если вакансии нет
     */
    public function getVacancy(GetVacancyQuery $query): VacancyDetails
    {
        return $this->readModel->get($query->userId, $query->vacancyId);
    }
}
