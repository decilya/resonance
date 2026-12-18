<?php

declare(strict_types=1);

namespace App\Module\Filter\Domain\Rules;

use App\Module\Filter\Domain\FilterSettings;
use App\Module\Filter\Domain\HardFilterRuleInterface;
use App\Module\Filter\Domain\RuleVerdict;
use App\Module\Vacancy\Domain\Vacancy;

/**
 * Правило «наименьшая зарплата». Если зарплата не указана и владелец запретил такие вакансии — отсев.
 *
 * Пороги владельца заданы в рублях, поэтому вакансии в другой валюте по зарплате не отсеиваются:
 * сравнивать их без курса нельзя, а ошибочный отсев хуже лишнего пропуска (решает модель).
 */
final class MinimumSalaryRule implements HardFilterRuleInterface
{
    /** Валюта, в которой задан порог владельца: вакансии в другой валюте по зарплате не отсеиваются. */
    public const string THRESHOLD_CURRENCY = 'RUB';

    /**
     * Имя правила для причины отсева и сводки.
     *
     * @return string Имя правила
     */
    #[\Override]
    public function name(): string
    {
        return 'minimum_salary';
    }

    /**
     * Приоритет проверки: первым, как самое дешёвое и однозначное правило.
     *
     * @return int Приоритет
     */
    #[\Override]
    public static function priority(): int
    {
        return 100;
    }

    /**
     * Проверяет зарплату вакансии против порога владельца.
     *
     * @param Vacancy $vacancy Проверяемая вакансия
     * @param FilterSettings $settings Настройки отбора
     * @return RuleVerdict Подходит или отсеяна
     */
    #[\Override]
    public function evaluate(Vacancy $vacancy, FilterSettings $settings): RuleVerdict
    {
        $salary = $vacancy->salary;
        $offeredAmount = $salary->effectiveAmount();

        if ($offeredAmount === null) {
            return $settings->allowUnspecifiedSalary
                ? RuleVerdict::pass()
                : RuleVerdict::reject('Зарплата не указана, а отклики на такие вакансии запрещены');
        }
        if ($settings->minSalary === null || $salary->currency !== self::THRESHOLD_CURRENCY) {
            return RuleVerdict::pass();
        }

        return $offeredAmount >= $settings->minSalary
            ? RuleVerdict::pass()
            : RuleVerdict::reject(sprintf('Зарплата %d ниже порога %d', $offeredAmount, $settings->minSalary));
    }
}
