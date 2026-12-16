<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

use DateTimeImmutable;

/**
 * Вакансия в списке: основные поля и итог отбора. Без полного описания.
 */
final class VacancySummary
{
    /**
     * @param string $id UUID вакансии
     * @param string $hhVacancyId Номер на hh.ru
     * @param string $title Название
     * @param string|null $companyName Работодатель
     * @param int|null $salaryFrom Зарплата от; null — не указана
     * @param int|null $salaryTo Зарплата до; null — не указана
     * @param string|null $currency Валюта зарплаты
     * @param string|null $city Город
     * @param string $url Ссылка на вакансию
     * @param string|null $codeWord Кодовое слово
     * @param DateTimeImmutable $publishedAt Когда опубликована
     * @param VacancyEvaluationState $evaluationState Итог отбора
     * @param string|null $evaluationReason Причина отсева либо пояснение модели; null, пока отбор не выполнен
     * @param int|null $aiScore Оценка модели 0–100; null, если модель не оценивала
     */
    public function __construct(
        public readonly string $id,
        public readonly string $hhVacancyId,
        public readonly string $title,
        public readonly ?string $companyName,
        public readonly ?int $salaryFrom,
        public readonly ?int $salaryTo,
        public readonly ?string $currency,
        public readonly ?string $city,
        public readonly string $url,
        public readonly ?string $codeWord,
        public readonly DateTimeImmutable $publishedAt,
        public readonly VacancyEvaluationState $evaluationState,
        public readonly ?string $evaluationReason,
        public readonly ?int $aiScore,
    ) {
    }
}
