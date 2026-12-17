<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Filter\Domain\VacancyEvaluation;
use App\Module\Filter\Domain\VacancyEvaluationRepositoryInterface;

/**
 * Хранилище оценок в памяти: уникальность по паре «вакансия и пользователь».
 */
final class InMemoryVacancyEvaluationRepository implements VacancyEvaluationRepositoryInterface
{
    /** @var array<string, VacancyEvaluation> Оценки по ключу «вакансия:пользователь» */
    public array $evaluations = [];

    /**
     * Сохраняет оценку, если пары «вакансия и пользователь» ещё не было.
     *
     * @param VacancyEvaluation $evaluation Оценка
     * @return bool true, если оценка новая
     */
    #[\Override]
    public function insertIfNew(VacancyEvaluation $evaluation): bool
    {
        $uniqueKey = $evaluation->vacancyId . ':' . $evaluation->userId;
        if (isset($this->evaluations[$uniqueKey])) {
            return false;
        }
        $this->evaluations[$uniqueKey] = $evaluation;

        return true;
    }

    /**
     * Ищет оценку пары.
     *
     * @param string $vacancyId Вакансия
     * @param string $userId Пользователь
     * @return VacancyEvaluation|null Оценка либо null
     */
    #[\Override]
    public function find(string $vacancyId, string $userId): ?VacancyEvaluation
    {
        return $this->evaluations[$vacancyId . ':' . $userId] ?? null;
    }

    /**
     * Удаляет оценку пары.
     *
     * @param string $vacancyId UUID вакансии
     * @param string $userId UUID пользователя
     * @return void
     */
    #[\Override]
    public function delete(string $vacancyId, string $userId): void
    {
        unset($this->evaluations[$vacancyId . ':' . $userId]);
    }
}
