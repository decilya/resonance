<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Infrastructure;

use App\Module\Vacancy\Domain\SearchQuery;
use App\Module\Vacancy\Domain\SearchQueryRepositoryInterface;
use App\Shared\Infrastructure\Persistence\TypedRow;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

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

    /**
     * Считает включённые фразы владельца.
     *
     * @param string $userId UUID владельца
     * @return int Число фраз
     */
    #[\Override]
    public function countActive(string $userId): int
    {
        return (new TypedRow(['count' => $this->connection->fetchOne('SELECT COUNT(*) FROM search_queries WHERE user_id = :userId AND is_active', ['userId' => $userId])]))->int('count');
    }

    /**
     * Добавляет фразу или включает существующую одним запросом.
     *
     * @param string $userId UUID владельца
     * @param string $queryText Текст фразы
     * @return SearchQuery Фраза
     */
    #[\Override]
    public function add(string $userId, string $queryText): SearchQuery
    {
        $row = $this->connection->fetchAssociative(
            'INSERT INTO search_queries (id, user_id, query_text) VALUES (:id, :userId, :queryText)
             ON CONFLICT (user_id, query_text) DO UPDATE SET is_active = TRUE
             RETURNING id, query_text',
            ['id' => Uuid::v7()->toRfc4122(), 'userId' => $userId, 'queryText' => $queryText],
        );
        $queryRow = new TypedRow($row === false ? [] : $row);

        return new SearchQuery($queryRow->string('id'), $queryRow->string('query_text'));
    }

    /**
     * Удаляет фразу владельца.
     *
     * @param string $userId UUID владельца
     * @param string $searchQueryId UUID фразы
     * @return bool true, если строка удалена
     */
    #[\Override]
    public function delete(string $userId, string $searchQueryId): bool
    {
        return $this->connection->executeStatement('DELETE FROM search_queries WHERE id = :id AND user_id = :userId', ['id' => $searchQueryId, 'userId' => $userId]) === 1;
    }
}
