<?php

declare(strict_types=1);

namespace App\Module\Filter\Infrastructure;

use App\Module\Filter\Domain\VacancyEvaluation;
use App\Module\Filter\Domain\VacancyEvaluationRepositoryInterface;
use App\Shared\Infrastructure\Persistence\TypedRow;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Хранилище оценок на PostgreSQL. Идемпотентность — уникальный ключ (vacancy_id, user_id)
 * и INSERT ... ON CONFLICT DO NOTHING.
 */
final class DoctrineVacancyEvaluationRepository implements VacancyEvaluationRepositoryInterface
{
    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Вставляет оценку, если пары «вакансия и пользователь» ещё не было.
     *
     * @param VacancyEvaluation $evaluation Оценка
     * @return bool true, если строка вставлена
     */
    #[\Override]
    public function insertIfNew(VacancyEvaluation $evaluation): bool
    {
        $insertedRows = $this->connection->executeStatement(
            'INSERT INTO vacancy_evaluations (
                 id, vacancy_id, user_id, hard_filter_passed, hard_filter_reason, ai_match, ai_score, ai_reason
             ) VALUES (
                 :id, :vacancyId, :userId, :hardPassed, :hardReason, :aiMatch, :aiScore, :aiReason
             )
             ON CONFLICT (vacancy_id, user_id) DO NOTHING',
            [
                'id' => $evaluation->id,
                'vacancyId' => $evaluation->vacancyId,
                'userId' => $evaluation->userId,
                'hardPassed' => $evaluation->hardFilterPassed,
                'hardReason' => $evaluation->hardFilterReason,
                'aiMatch' => $evaluation->aiMatch,
                'aiScore' => $evaluation->aiScore,
                'aiReason' => $evaluation->aiReason,
            ],
            ['hardPassed' => ParameterType::BOOLEAN, 'aiMatch' => ParameterType::BOOLEAN],
        );

        return $insertedRows === 1;
    }

    /**
     * Ищет оценку пары.
     *
     * @param string $vacancyId UUID вакансии
     * @param string $userId UUID пользователя
     * @return VacancyEvaluation|null Оценка либо null
     */
    #[\Override]
    public function find(string $vacancyId, string $userId): ?VacancyEvaluation
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, vacancy_id, user_id, hard_filter_passed, hard_filter_reason, ai_match, ai_score, ai_reason
             FROM vacancy_evaluations WHERE vacancy_id = :vacancyId AND user_id = :userId',
            ['vacancyId' => $vacancyId, 'userId' => $userId],
        );
        if ($row === false) {
            return null;
        }
        $evaluationRow = new TypedRow($row);

        return new VacancyEvaluation(
            $evaluationRow->string('id'),
            $evaluationRow->string('vacancy_id'),
            $evaluationRow->string('user_id'),
            $evaluationRow->bool('hard_filter_passed'),
            $evaluationRow->nullableString('hard_filter_reason'),
            $evaluationRow->nullableBool('ai_match'),
            $evaluationRow->nullableInt('ai_score'),
            $evaluationRow->nullableString('ai_reason'),
        );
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
        $this->connection->executeStatement(
            'DELETE FROM vacancy_evaluations WHERE vacancy_id = :vacancyId AND user_id = :userId',
            ['vacancyId' => $vacancyId, 'userId' => $userId],
        );
    }
}
