<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Запрос вакансии с оценкой по номеру.
 */
final class GetVacancyQuery
{
    /**
     * @param string $userId UUID владельца
     * @param string $vacancyId UUID вакансии
     */
    public function __construct(
        public readonly string $userId,
        public readonly string $vacancyId,
    ) {
    }
}
