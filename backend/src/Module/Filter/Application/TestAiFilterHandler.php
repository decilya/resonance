<?php

declare(strict_types=1);

namespace App\Module\Filter\Application;

use App\Module\Filter\Domain\FilterSettingsRepositoryInterface;
use App\Module\Vacancy\Domain\VacancyRepositoryInterface;
use OutOfBoundsException;

/**
 * Пробная оценка вакансии моделью с текущим текстом правил владельца, без сохранения и без событий
 * (POST /llm/test-filter): позволяет подбирать правила, не запуская конвейер. Простые правила не применяются:
 * они детерминированы, а проверяется именно модель.
 */
final class TestAiFilterHandler
{
    /**
     * @param AiVacancyFilterInterface $aiFilter Оценка моделью
     * @param VacancyRepositoryInterface $vacancies Хранилище вакансий
     * @param FilterSettingsRepositoryInterface $settings Настройки отбора владельца
     */
    public function __construct(
        private readonly AiVacancyFilterInterface $aiFilter,
        private readonly VacancyRepositoryInterface $vacancies,
        private readonly FilterSettingsRepositoryInterface $settings,
    ) {
    }

    /**
     * Оценивает вакансию моделью.
     *
     * @param string $userId UUID владельца
     * @param string $vacancyId UUID вакансии
     * @return AiDecision Подходит ли, оценка и причина
     * @throws OutOfBoundsException Если вакансии нет
     * @throws AiFilterUnavailableException Если модель недоступна
     * @throws AiFilterResponseInvalidException Если модель нарушила форму ответа
     */
    public function testAiFilter(string $userId, string $vacancyId): AiDecision
    {
        return $this->aiFilter->evaluate($this->vacancies->getById($vacancyId), $this->settings->get($userId)->aiFilterPrompt);
    }
}
