<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Итог отбора вакансии для владельца.
 */
enum VacancyEvaluationState: string
{
    /** Вакансия прошла правила и модель (или модель выключена). */
    case Passed = 'passed';

    /** Вакансия отсеяна правилом или моделью. */
    case Rejected = 'rejected';

    /** Отбор ещё не выполнен. */
    case Pending = 'pending';
}
