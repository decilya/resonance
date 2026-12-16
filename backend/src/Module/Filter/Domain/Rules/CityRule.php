<?php

declare(strict_types=1);

namespace App\Module\Filter\Domain\Rules;

use App\Module\Filter\Domain\FilterSettings;
use App\Module\Filter\Domain\HardFilterRuleInterface;
use App\Module\Filter\Domain\RuleVerdict;
use App\Module\Vacancy\Domain\Vacancy;

/**
 * Правило «город». Пустой список владельца означает «любой город».
 * Если hh.ru город не сообщил, вакансию не отсеиваем: решит модель.
 */
final class CityRule implements HardFilterRuleInterface
{
    /**
     * Имя правила для причины отсева и сводки.
     *
     * @return string Имя правила
     */
    #[\Override]
    public function name(): string
    {
        return 'city';
    }

    /**
     * Приоритет проверки.
     *
     * @return int Приоритет
     */
    #[\Override]
    public static function priority(): int
    {
        return 90;
    }

    /**
     * Проверяет город вакансии по списку владельца.
     *
     * @param Vacancy $vacancy Проверяемая вакансия
     * @param FilterSettings $settings Настройки отбора
     * @return RuleVerdict Подходит или отсеяна
     */
    #[\Override]
    public function evaluate(Vacancy $vacancy, FilterSettings $settings): RuleVerdict
    {
        if ($settings->cities === [] || $vacancy->city === null) {
            return RuleVerdict::pass();
        }

        return ListMembership::contains($settings->cities, $vacancy->city)
            ? RuleVerdict::pass()
            : RuleVerdict::reject(sprintf('Город «%s» не входит в список', $vacancy->city));
    }
}
