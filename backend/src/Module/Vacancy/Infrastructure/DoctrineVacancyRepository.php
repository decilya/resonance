<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Infrastructure;

use App\Module\Vacancy\Domain\SalaryRange;
use App\Module\Vacancy\Domain\Vacancy;
use App\Module\Vacancy\Domain\VacancyRepositoryInterface;
use App\Shared\Infrastructure\Persistence\TypedRow;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use OutOfBoundsException;

/**
 * Хранилище вакансий на PostgreSQL.
 *
 * Идемпотентность — на уровне базы: INSERT ... ON CONFLICT (hh_vacancy_id) DO NOTHING,
 * по числу вставленных строк определяем, новая ли вакансия (TZ 5.3).
 */
final class DoctrineVacancyRepository implements VacancyRepositoryInterface
{
    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Вставляет вакансию, если номера на hh.ru ещё нет.
     *
     * @param Vacancy $vacancy Вакансия
     * @return bool true, если строка вставлена; false, если вакансия уже была
     */
    #[\Override]
    public function insertIfNew(Vacancy $vacancy): bool
    {
        $insertedRows = $this->connection->executeStatement(
            'INSERT INTO vacancies (
                 id, hh_vacancy_id, title, description, company_name, company_hh_id,
                 salary_from, salary_to, currency, city, work_format, employment, url, code_word, published_at
             ) VALUES (
                 :id, :hhVacancyId, :title, :description, :companyName, :companyHhId,
                 :salaryFrom, :salaryTo, :currency, :city, :workFormat, :employment, :url, :codeWord, :publishedAt
             )
             ON CONFLICT (hh_vacancy_id) DO NOTHING',
            [
                'id' => $vacancy->id,
                'hhVacancyId' => $vacancy->hhVacancyId,
                'title' => $vacancy->title,
                'description' => $vacancy->description,
                'companyName' => $vacancy->companyName,
                'companyHhId' => $vacancy->companyHhId,
                'salaryFrom' => $vacancy->salary->from,
                'salaryTo' => $vacancy->salary->to,
                'currency' => $vacancy->salary->currency,
                'city' => $vacancy->city,
                'workFormat' => $vacancy->workFormat,
                'employment' => $vacancy->employment,
                'url' => $vacancy->url,
                'codeWord' => $vacancy->codeWord,
                'publishedAt' => $vacancy->publishedAt->format('Y-m-d H:i:sP'),
            ],
        );

        return $insertedRows === 1;
    }

    /**
     * Возвращает номера, которых нет в таблице вакансий.
     *
     * @param list<string> $hhVacancyIds Номера вакансий на hh.ru
     * @return list<string> Неизвестные номера в исходном порядке
     */
    #[\Override]
    public function filterUnknownHhIds(array $hhVacancyIds): array
    {
        if ($hhVacancyIds === []) {
            return [];
        }

        $knownIds = $this->connection->fetchFirstColumn(
            'SELECT hh_vacancy_id FROM vacancies WHERE hh_vacancy_id IN (:ids)',
            ['ids' => $hhVacancyIds],
            ['ids' => ArrayParameterType::STRING],
        );

        return array_values(array_diff($hhVacancyIds, array_filter($knownIds, is_string(...))));
    }

    /**
     * Читает вакансию по UUID.
     *
     * @param string $vacancyId UUID вакансии
     * @return Vacancy Найденная вакансия
     * @throws OutOfBoundsException Если вакансии нет
     */
    #[\Override]
    public function getById(string $vacancyId): Vacancy
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM vacancies WHERE id = :id', ['id' => $vacancyId]);
        if ($row === false) {
            throw new OutOfBoundsException(sprintf('Вакансия %s не найдена', $vacancyId));
        }

        $vacancyRow = new TypedRow($row);

        return new Vacancy(
            $vacancyRow->string('id'),
            $vacancyRow->string('hh_vacancy_id'),
            $vacancyRow->string('title'),
            $vacancyRow->string('description'),
            $vacancyRow->nullableString('company_name'),
            $vacancyRow->nullableString('company_hh_id'),
            new SalaryRange($vacancyRow->nullableInt('salary_from'), $vacancyRow->nullableInt('salary_to'), $vacancyRow->nullableString('currency')),
            $vacancyRow->nullableString('city'),
            $vacancyRow->nullableString('work_format'),
            $vacancyRow->nullableString('employment'),
            $vacancyRow->string('url'),
            $vacancyRow->nullableString('code_word'),
            new DateTimeImmutable($vacancyRow->string('published_at')),
        );
    }

    /**
     * Меняет кодовое слово вакансии.
     *
     * @param string $vacancyId UUID вакансии
     * @param string|null $codeWord Новое слово; null — убрать
     * @return void
     * @throws OutOfBoundsException Если вакансии нет
     */
    #[\Override]
    public function updateCodeWord(string $vacancyId, ?string $codeWord): void
    {
        $updatedRows = $this->connection->executeStatement(
            'UPDATE vacancies SET code_word = :codeWord WHERE id = :id',
            ['id' => $vacancyId, 'codeWord' => $codeWord],
        );
        if ($updatedRows === 0) {
            throw new OutOfBoundsException(sprintf('Вакансия %s не найдена', $vacancyId));
        }
    }
}
