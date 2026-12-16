<?php

declare(strict_types=1);

namespace App\Module\Filter\Infrastructure;

use App\Module\Filter\Domain\VacancyEvaluation;
use App\Module\Filter\Domain\VacancyEvaluationRepositoryInterface;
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
}
