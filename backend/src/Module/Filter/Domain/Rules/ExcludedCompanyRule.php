<?php

declare(strict_types=1);

namespace App\Module\Filter\Domain\Rules;

use App\Module\Filter\Domain\FilterSettings;
use App\Module\Filter\Domain\HardFilterRuleInterface;
use App\Module\Filter\Domain\RuleVerdict;
use App\Module\Vacancy\Domain\Vacancy;

/**
 * Правило «исключённые компании»: по названию (без учёта регистра) или по номеру работодателя на hh.ru.
 */
final class ExcludedCompanyRule implements HardFilterRuleInterface
{
    /**
     * Имя правила для причины отсева и сводки.
     *
     * @return string Имя правила
     */
    #[\Override]
    public function name(): string
    {
        return 'excluded_company';
    }

    /**
     * Приоритет проверки: последним среди простых правил.
     *
     * @return int Приоритет
     */
    #[\Override]
    public static function priority(): int
    {
        return 50;
    }

    /**
     * Проверяет работодателя вакансии по списку исключённых.
     *
     * @param Vacancy $vacancy Проверяемая вакансия
     * @param FilterSettings $settings Настройки отбора
     * @return RuleVerdict Подходит или отсеяна
     */
    #[\Override]
    public function evaluate(Vacancy $vacancy, FilterSettings $settings): RuleVerdict
    {
        $isExcludedByName = $vacancy->companyName !== null
            && ListMembership::contains($settings->excludedCompanies, $vacancy->companyName);
        $isExcludedById = $vacancy->companyHhId !== null
            && ListMembership::contains($settings->excludedCompanies, $vacancy->companyHhId);

        return $isExcludedByName || $isExcludedById
            ? RuleVerdict::reject(sprintf('Компания «%s» в списке исключённых', $vacancy->companyName ?? $vacancy->companyHhId ?? ''))
            : RuleVerdict::pass();
    }
}
