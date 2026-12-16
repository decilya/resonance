<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Вакансия целиком вместе с оценкой (GET /vacancies/{id}).
 */
final class VacancyDetails
{
    /**
     * @param VacancySummary $summary Основные поля и итог отбора
     * @param string $description Полное описание
     * @param string|null $workFormat Формат работы: remote, office, hybrid
     * @param string|null $employment Занятость
     */
    public function __construct(
        public readonly VacancySummary $summary,
        public readonly string $description,
        public readonly ?string $workFormat,
        public readonly ?string $employment,
    ) {
    }
}
