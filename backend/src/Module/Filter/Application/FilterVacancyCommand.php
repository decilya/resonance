<?php

declare(strict_types=1);

namespace App\Module\Filter\Application;

use App\Module\Filter\Domain\FilterSettings;
use App\Module\Vacancy\Domain\Vacancy;

/**
 * Задание на отбор: вакансия, настройки владельца и сам владелец.
 */
final class FilterVacancyCommand
{
    /**
     * @param Vacancy $vacancy Отбираемая вакансия
     * @param FilterSettings $settings Настройки отбора владельца
     * @param string $userId UUID владельца
     */
    public function __construct(
        public readonly Vacancy $vacancy,
        public readonly FilterSettings $settings,
        public readonly string $userId,
    ) {
    }
}
