<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Infrastructure;

use App\Module\Vacancy\Domain\SearchQuery;
use App\Module\Vacancy\Domain\SearchQueryRepositoryInterface;
use App\Shared\Infrastructure\Persistence\TypedRow;
use Doctrine\DBAL\Connection;

/**
 * Поисковые фразы в таблице search_queries.
 */
final class DbalSearchQueryRepository implements SearchQueryRepositoryInterface
{
    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Читает включённые фразы; порядок — по номеру (UUID v7 растёт со временем).
     *
     * @return list<SearchQuery> Включённые фразы
     */
    #[\Override]
    public function findActive(): array
    {
        $queries = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, query_text FROM search_queries WHERE is_active ORDER BY id') as $row) {
            $queryRow = new TypedRow($row);
            $queries[] = new SearchQuery($queryRow->string('id'), $queryRow->string('query_text'));
        }

        return $queries;
    }
}
