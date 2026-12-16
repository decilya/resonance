<?php

declare(strict_types=1);

namespace App\Module\Filter\Domain;

/**
 * Хранилище оценок вакансий. Уникальность — по паре «вакансия и пользователь».
 */
interface VacancyEvaluationRepositoryInterface
{
    /**
     * Сохраняет оценку, если для пары «вакансия и пользователь» её ещё не было.
     *
     * @param VacancyEvaluation $evaluation Оценка
     * @return bool true, если оценка новая и сохранена; false, если уже была (повторная обработка)
     */
    public function insertIfNew(VacancyEvaluation $evaluation): bool;
}
