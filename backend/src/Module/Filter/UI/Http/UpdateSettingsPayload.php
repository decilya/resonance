<?php

declare(strict_types=1);

namespace App\Module\Filter\UI\Http;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Тело запроса PUT /settings: настройки отбора вакансий. Ограничения — из TZ 6.4.
 */
final class UpdateSettingsPayload
{
    /**
     * @param int|null $minSalary Наименьшая приемлемая зарплата; null — порога нет
     * @param bool $allowUnspecifiedSalary Откликаться ли на вакансии без указанной зарплаты
     * @param list<string> $cities Допустимые города (пусто — любой)
     * @param list<string> $workFormats Допустимые форматы работы: remote, office, hybrid (пусто — любой)
     * @param list<string> $employmentTypes Допустимая занятость: full, part (пусто — любая)
     * @param list<string> $stopWords Стоп-слова, не больше 50
     * @param list<string> $excludedCompanies Исключённые компании (названия или номера на hh.ru)
     * @param bool $aiFilterEnabled Включена ли оценка моделью
     * @param string $aiFilterPrompt Свободный текст правил для модели, до 8000 знаков
     */
    public function __construct(
        #[Assert\PositiveOrZero]
        public readonly ?int $minSalary,
        public readonly bool $allowUnspecifiedSalary,
        #[Assert\Count(max: 100)]
        #[Assert\All([new Assert\Type('string'), new Assert\Length(max: 100)])]
        public readonly array $cities,
        #[Assert\All([new Assert\Choice(choices: ['remote', 'office', 'hybrid'])])]
        public readonly array $workFormats,
        #[Assert\All([new Assert\Choice(choices: ['full', 'part'])])]
        public readonly array $employmentTypes,
        #[Assert\Count(max: 50)]
        #[Assert\All([new Assert\Type('string'), new Assert\Length(max: 100)])]
        public readonly array $stopWords,
        #[Assert\Count(max: 200)]
        #[Assert\All([new Assert\Type('string'), new Assert\Length(max: 200)])]
        public readonly array $excludedCompanies,
        public readonly bool $aiFilterEnabled,
        #[Assert\Length(max: 8000)]
        public readonly string $aiFilterPrompt,
    ) {
    }
}
