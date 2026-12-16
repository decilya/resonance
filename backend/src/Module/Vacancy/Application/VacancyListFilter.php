<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Какие вакансии показывать в списке: все, прошедшие отбор или отсеянные.
 */
enum VacancyListFilter: string
{
    case All = 'all';
    case Passed = 'passed';
    case Rejected = 'rejected';
}
