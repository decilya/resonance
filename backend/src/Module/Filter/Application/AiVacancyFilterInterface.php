<?php

declare(strict_types=1);

namespace App\Module\Filter\Application;

use App\Module\Vacancy\Domain\Vacancy;

/**
 * Оценка вакансии языковой моделью по свободному тексту правил владельца.
 */
interface AiVacancyFilterInterface
{
    /**
     * Оценивает вакансию.
     *
     * @param Vacancy $vacancy Вакансия
     * @param string $rulesPrompt Свободный текст правил владельца
     * @return AiDecision Решение модели с оценкой и причиной
     * @throws AiFilterUnavailableException Если модель недоступна (временная неудача)
     * @throws AiFilterResponseInvalidException Если модель дважды нарушила форму ответа
     */
    public function evaluate(Vacancy $vacancy, string $rulesPrompt): AiDecision;
}
