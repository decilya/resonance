<?php

declare(strict_types=1);

namespace App\Module\Filter\Domain\Rules;

use App\Module\Filter\Domain\FilterSettings;
use App\Module\Filter\Domain\HardFilterRuleInterface;
use App\Module\Filter\Domain\RuleVerdict;
use App\Module\Vacancy\Domain\Vacancy;

/**
 * Правило стоп-слов: ни одно из них не должно встречаться в названии или описании.
 * Сравнение без учёта регистра и по целым словам («продажа» не срабатывает на «продажами»).
 */
final class StopWordRule implements HardFilterRuleInterface
{
    /**
     * Имя правила для причины отсева и сводки.
     *
     * @return string Имя правила
     */
    #[\Override]
    public function name(): string
    {
        return 'stop_word';
    }

    /**
     * Приоритет проверки.
     *
     * @return int Приоритет
     */
    #[\Override]
    public static function priority(): int
    {
        return 60;
    }

    /**
     * Ищет стоп-слова владельца в названии и описании вакансии.
     *
     * @param Vacancy $vacancy Проверяемая вакансия
     * @param FilterSettings $settings Настройки отбора
     * @return RuleVerdict Подходит или отсеяна с названием сработавшего слова
     */
    #[\Override]
    public function evaluate(Vacancy $vacancy, FilterSettings $settings): RuleVerdict
    {
        $vacancyText = $vacancy->title . "\n" . $vacancy->description;

        foreach ($settings->stopWords as $stopWord) {
            $trimmedStopWord = trim($stopWord);
            if ($trimmedStopWord === '') {
                continue;
            }
            // Границы слова — любые не буквы и не цифры; \b в PCRE плохо дружит с кириллицей и знаками вроде «+».
            $wholeWordPattern = '/(?<![\p{L}\p{N}_])' . preg_quote($trimmedStopWord, '/') . '(?![\p{L}\p{N}_])/iu';
            if (preg_match($wholeWordPattern, $vacancyText) === 1) {
                return RuleVerdict::reject(sprintf('Стоп-слово «%s» встречается в вакансии', $trimmedStopWord));
            }
        }

        return RuleVerdict::pass();
    }
}
