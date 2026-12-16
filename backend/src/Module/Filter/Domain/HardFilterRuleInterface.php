<?php

declare(strict_types=1);

namespace App\Module\Filter\Domain;

use App\Module\Vacancy\Domain\Vacancy;

/**
 * Жёсткое правило отбора. Новое правило добавляется новой реализацией с меткой
 * app.filter.hard_rule, правки обработчика не нужны (TZ 6.1, 8.4).
 */
interface HardFilterRuleInterface
{
    /**
     * Стабильное имя правила: попадает в причину отсева («hard:имя») и в сводку.
     *
     * @return string Имя правила в snake_case
     */
    public function name(): string;

    /**
     * Приоритет проверки: чем больше число, тем раньше правило проверяется.
     * Статический, потому что контейнер читает его при сборке, не создавая правило.
     *
     * @return int Приоритет
     */
    public static function priority(): int;

    /**
     * Проверяет вакансию по настройкам владельца.
     *
     * @param Vacancy $vacancy Проверяемая вакансия
     * @param FilterSettings $settings Настройки отбора
     * @return RuleVerdict Подходит или отсеяна с причиной
     */
    public function evaluate(Vacancy $vacancy, FilterSettings $settings): RuleVerdict;
}
