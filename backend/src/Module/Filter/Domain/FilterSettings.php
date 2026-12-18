<?php

declare(strict_types=1);

namespace App\Module\Filter\Domain;

/**
 * Настройки отбора вакансий владельца: простые правила и оценка моделью.
 *
 * Неизменяемый объект-значение. Пустой список в любом из списков означает «без ограничений».
 */
final readonly class FilterSettings
{
    /**
     * @param int|null $minSalary Наименьшая приемлемая зарплата; null — порога нет
     * @param bool $allowUnspecifiedSalary true — откликаться и на вакансии без указанной зарплаты
     * @param list<string> $cities Допустимые города; пусто — любой
     * @param list<string> $workFormats Допустимые форматы работы (remote, office, hybrid); пусто — любой
     * @param list<string> $employmentTypes Допустимые виды занятости (full, part); пусто — любая
     * @param list<string> $stopWords Стоп-слова: вакансия с любым из них отсеивается
     * @param list<string> $excludedCompanies Исключённые компании (названия или номера на hh.ru)
     * @param bool $aiFilterEnabled Включена ли оценка языковой моделью
     * @param string $aiFilterPrompt Свободный текст правил для модели
     */
    public function __construct(
        public ?int $minSalary,
        public bool $allowUnspecifiedSalary,
        public array $cities,
        public array $workFormats,
        public array $employmentTypes,
        public array $stopWords,
        public array $excludedCompanies,
        public bool $aiFilterEnabled,
        public string $aiFilterPrompt,
    ) {
    }
}
