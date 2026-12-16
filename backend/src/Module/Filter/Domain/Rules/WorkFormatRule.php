<?php

declare(strict_types=1);

namespace App\Module\Filter\Domain\Rules;

use App\Module\Filter\Domain\FilterSettings;
use App\Module\Filter\Domain\HardFilterRuleInterface;
use App\Module\Filter\Domain\RuleVerdict;
use App\Module\Vacancy\Domain\Vacancy;

/**
 * Правило «формат работы» (remote, office, hybrid). Пустой список означает «любой».
 * Если hh.ru формат не сообщил, вакансию не отсеиваем.
 */
final class WorkFormatRule implements HardFilterRuleInterface
{
    /**
     * Имя правила для причины отсева и сводки.
     *
     * @return string Имя правила
     */
    #[\Override]
    public function name(): string
    {
        return 'work_format';
    }

    /**
     * Приоритет проверки.
     *
     * @return int Приоритет
     */
    #[\Override]
    public static function priority(): int
    {
        return 80;
    }

    /**
     * Проверяет формат работы вакансии по списку владельца.
     *
     * @param Vacancy $vacancy Проверяемая вакансия
     * @param FilterSettings $settings Настройки отбора
     * @return RuleVerdict Подходит или отсеяна
     */
    #[\Override]
    public function evaluate(Vacancy $vacancy, FilterSettings $settings): RuleVerdict
    {
        if ($settings->workFormats === [] || $vacancy->workFormat === null) {
            return RuleVerdict::pass();
        }

        return ListMembership::contains($settings->workFormats, $vacancy->workFormat)
            ? RuleVerdict::pass()
            : RuleVerdict::reject(sprintf('Формат работы «%s» не входит в список', $vacancy->workFormat));
    }
}
