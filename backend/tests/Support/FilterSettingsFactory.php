<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Filter\Domain\FilterSettings;

/**
 * Фабрика настроек отбора для тестов: по умолчанию «ничего не ограничено».
 */
final class FilterSettingsFactory
{
    /**
     * Собирает настройки; незаданные поля — «без ограничений».
     *
     * @param int|null $minSalary Минимальная зарплата
     * @param bool $allowUnspecifiedSalary Откликаться ли на вакансии без указанной зарплаты
     * @param list<string> $cities Города (пусто — любой)
     * @param list<string> $workFormats Форматы работы (пусто — любой)
     * @param list<string> $employmentTypes Виды занятости (пусто — любая)
     * @param list<string> $stopWords Стоп-слова
     * @param list<string> $excludedCompanies Исключённые компании
     * @param bool $aiFilterEnabled Включена ли оценка моделью
     * @param string $aiFilterPrompt Текст правил для модели
     * @return FilterSettings Настройки для теста
     */
    public static function create(
        ?int $minSalary = null,
        bool $allowUnspecifiedSalary = true,
        array $cities = [],
        array $workFormats = [],
        array $employmentTypes = [],
        array $stopWords = [],
        array $excludedCompanies = [],
        bool $aiFilterEnabled = false,
        string $aiFilterPrompt = '',
    ): FilterSettings {
        return new FilterSettings(
            $minSalary,
            $allowUnspecifiedSalary,
            $cities,
            $workFormats,
            $employmentTypes,
            $stopWords,
            $excludedCompanies,
            $aiFilterEnabled,
            $aiFilterPrompt,
        );
    }
}
