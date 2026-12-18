<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Infrastructure;

use App\Module\Vacancy\Application\VacancyDetails;
use App\Module\Vacancy\Application\VacancyEvaluationState;
use App\Module\Vacancy\Application\VacancyListFilter;
use App\Module\Vacancy\Application\VacancyPage;
use App\Module\Vacancy\Application\VacancyReadModelInterface;
use App\Module\Vacancy\Application\VacancySummary;
use App\Shared\Infrastructure\Persistence\TypedRow;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use OutOfBoundsException;

/**
 * Список и карточка вакансий с оценкой владельца (LEFT JOIN: у неоценённых вакансий оценки нет).
 */
final class DbalVacancyReadModel implements VacancyReadModelInterface
{
    /** Условие «отсеяна»: простым правилом или моделью. */
    private const string REJECTED_CONDITION = '(e.hard_filter_passed = FALSE OR e.ai_match = FALSE)';

    /** Условие «прошла»: оценка есть, правила пройдены, модель не против. */
    private const string PASSED_CONDITION = '(e.id IS NOT NULL AND e.hard_filter_passed = TRUE AND (e.ai_match IS NULL OR e.ai_match = TRUE))';

    /** Столбцы краткого описания вместе с оценкой. */
    private const string SUMMARY_COLUMNS = 'v.id, v.hh_vacancy_id, v.title, v.company_name, v.salary_from, v.salary_to, v.currency, v.city, v.url,
        v.code_word, v.published_at, e.id AS evaluation_id, e.hard_filter_passed, e.hard_filter_reason, e.ai_match, e.ai_score, e.ai_reason';

    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Читает страницу списка.
     *
     * @param string $userId UUID владельца
     * @param VacancyListFilter $filter Фильтр
     * @param int $page Номер страницы с 1
     * @param int $perPage Размер страницы
     * @return VacancyPage Страница и общее число
     */
    #[\Override]
    public function list(string $userId, VacancyListFilter $filter, int $page, int $perPage): VacancyPage
    {
        $filterCondition = match ($filter) {
            VacancyListFilter::All => 'TRUE',
            VacancyListFilter::Passed => self::PASSED_CONDITION,
            VacancyListFilter::Rejected => self::REJECTED_CONDITION,
        };
        $from = 'FROM vacancies v LEFT JOIN vacancy_evaluations e ON e.vacancy_id = v.id AND e.user_id = :userId WHERE ' . $filterCondition;

        $totalRow = $this->connection->fetchAssociative('SELECT COUNT(*) AS total ' . $from, ['userId' => $userId]);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT ' . self::SUMMARY_COLUMNS . ' ' . $from . ' ORDER BY v.published_at DESC, v.id LIMIT :limit OFFSET :offset',
            ['userId' => $userId, 'limit' => $perPage, 'offset' => ($page - 1) * $perPage],
        );

        return new VacancyPage(
            array_map(fn (array $row): VacancySummary => $this->toSummary(new TypedRow($row)), $rows),
            (new TypedRow($totalRow === false ? [] : $totalRow))->int('total'),
        );
    }

    /**
     * Читает вакансию целиком.
     *
     * @param string $userId UUID владельца
     * @param string $vacancyId UUID вакансии
     * @return VacancyDetails Вакансия с оценкой
     * @throws OutOfBoundsException Если вакансии нет
     */
    #[\Override]
    public function get(string $userId, string $vacancyId): VacancyDetails
    {
        $row = $this->connection->fetchAssociative(
            'SELECT ' . self::SUMMARY_COLUMNS . ', v.description, v.work_format, v.employment
             FROM vacancies v LEFT JOIN vacancy_evaluations e ON e.vacancy_id = v.id AND e.user_id = :userId
             WHERE v.id = :id',
            ['userId' => $userId, 'id' => $vacancyId],
        );
        if ($row === false) {
            throw new OutOfBoundsException(sprintf('Вакансия %s не найдена', $vacancyId));
        }
        $vacancyRow = new TypedRow($row);

        return new VacancyDetails(
            $this->toSummary($vacancyRow),
            $vacancyRow->string('description'),
            $vacancyRow->nullableString('work_format'),
            $vacancyRow->nullableString('employment'),
        );
    }

    /**
     * Собирает краткое описание из строки запроса.
     *
     * @param TypedRow $row Строка с основными столбцами и столбцами оценки
     * @return VacancySummary Краткое описание
     */
    private function toSummary(TypedRow $row): VacancySummary
    {
        $hasEvaluation = $row->nullableString('evaluation_id') !== null;
        $hardPassed = $hasEvaluation && $row->bool('hard_filter_passed');
        $aiMatch = $hasEvaluation ? $row->nullableBool('ai_match') : null;

        $state = match (true) {
            !$hasEvaluation => VacancyEvaluationState::Pending,
            !$hardPassed || $aiMatch === false => VacancyEvaluationState::Rejected,
            default => VacancyEvaluationState::Passed,
        };

        return new VacancySummary(
            $row->string('id'),
            $row->string('hh_vacancy_id'),
            $row->string('title'),
            $row->nullableString('company_name'),
            $row->nullableInt('salary_from'),
            $row->nullableInt('salary_to'),
            $row->nullableString('currency'),
            $row->nullableString('city'),
            $row->string('url'),
            $row->nullableString('code_word'),
            new DateTimeImmutable($row->string('published_at')),
            $state,
            !$hasEvaluation ? null : ($hardPassed ? $row->nullableString('ai_reason') : $row->nullableString('hard_filter_reason')),
            $row->nullableInt('ai_score'),
        );
    }
}
