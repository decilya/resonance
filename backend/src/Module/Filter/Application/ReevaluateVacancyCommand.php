<?php

declare(strict_types=1);

namespace App\Module\Filter\Application;

/**
 * Задание оценить вакансию заново (ручное вмешательство владельца).
 */
final class ReevaluateVacancyCommand
{
    /**
     * @param string $vacancyId UUID вакансии
     */
    public function __construct(public readonly string $vacancyId)
    {
    }
}
