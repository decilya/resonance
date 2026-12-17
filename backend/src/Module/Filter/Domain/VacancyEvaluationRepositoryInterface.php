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

    /**
     * Ищет сохранённую оценку пары «вакансия и пользователь».
     * Нужна обработчику, чтобы при повторной доставке не гонять дорогую модель заново.
     *
     * @param string $vacancyId UUID вакансии
     * @param string $userId UUID пользователя
     * @return VacancyEvaluation|null Оценка либо null, если пара ещё не оценивалась (осмысленное «нет»)
     */
    public function find(string $vacancyId, string $userId): ?VacancyEvaluation;

    /**
     * Удаляет оценку пары «вакансия и пользователь», чтобы вакансию можно было оценить заново (ручное вмешательство).
     *
     * @param string $vacancyId UUID вакансии
     * @param string $userId UUID пользователя
     * @return void
     */
    public function delete(string $vacancyId, string $userId): void;
}
