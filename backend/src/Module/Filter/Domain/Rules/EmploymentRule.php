<?php

declare(strict_types=1);

namespace App\Module\Filter\Domain\Rules;

use App\Module\Filter\Domain\FilterSettings;
use App\Module\Filter\Domain\HardFilterRuleInterface;
use App\Module\Filter\Domain\RuleVerdict;
use App\Module\Vacancy\Domain\Vacancy;

/**
 * Правило «занятость» (полная, подработка). Пустой список означает «любая».
 * Если hh.ru занятость не сообщил, вакансию не отсеиваем.
 */
final class EmploymentRule implements HardFilterRuleInterface
{
    /**
     * Имя правила для причины отсева и сводки.
     *
     * @return string Имя правила
     */
    #[\Override]
    public function name(): string
    {
        return 'employment';
    }

    /**
     * Приоритет проверки.
     *
     * @return int Приоритет
     */
    #[\Override]
    public static function priority(): int
    {
        return 70;
    }

    /**
     * Проверяет занятость вакансии по списку владельца.
     *
     * @param Vacancy $vacancy Проверяемая вакансия
     * @param FilterSettings $settings Настройки отбора
     * @return RuleVerdict Подходит или отсеяна
     */
    #[\Override]
    public function evaluate(Vacancy $vacancy, FilterSettings $settings): RuleVerdict
    {
        if ($settings->employmentTypes === [] || $vacancy->employment === null) {
            return RuleVerdict::pass();
        }

        return ListMembership::contains($settings->employmentTypes, $vacancy->employment)
            ? RuleVerdict::pass()
            : RuleVerdict::reject(sprintf('Занятость «%s» не входит в список', $vacancy->employment));
    }
}
