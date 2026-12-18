<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Vacancy\Domain\SearchQuery;
use App\Module\Vacancy\Domain\SearchQueryRepositoryInterface;

/**
 * Хранилище поисковых фраз в памяти для тестов; уникальность пары «владелец и текст» — как в базе.
 */
final class InMemorySearchQueryRepository implements SearchQueryRepositoryInterface
{
    /** @var array<string, array{userId: string, query: SearchQuery}> Фразы по номерам */
    private array $queriesById = [];

    /**
     * @param list<SearchQuery> $activeQueries Фразы, которые уже есть (у владельца «owner-1»)
     */
    public function __construct(array $activeQueries = [])
    {
        foreach ($activeQueries as $query) {
            $this->queriesById[$query->id] = ['userId' => 'owner-1', 'query' => $query];
        }
    }

    /**
     * Все фразы (в памяти все включены).
     *
     * @return list<SearchQuery> Фразы
     */
    #[\Override]
    public function findActive(): array
    {
        return array_values(array_map(static fn (array $entry): SearchQuery => $entry['query'], $this->queriesById));
    }

    /**
     * Сколько фраз у владельца.
     *
     * @param string $userId Владелец
     * @return int Число
     */
    #[\Override]
    public function countActive(string $userId): int
    {
        return count(array_filter($this->queriesById, static fn (array $entry): bool => $entry['userId'] === $userId));
    }

    /**
     * Добавляет фразу либо возвращает существующую с тем же текстом.
     *
     * @param string $userId Владелец
     * @param string $queryText Текст
     * @return SearchQuery Фраза
     */
    #[\Override]
    public function add(string $userId, string $queryText): SearchQuery
    {
        foreach ($this->queriesById as $entry) {
            if ($entry['userId'] === $userId && $entry['query']->queryText === $queryText) {
                return $entry['query'];
            }
        }
        $query = new SearchQuery('q-' . (count($this->queriesById) + 1), $queryText);
        $this->queriesById[$query->id] = ['userId' => $userId, 'query' => $query];

        return $query;
    }

    /**
     * Удаляет фразу владельца.
     *
     * @param string $userId Владелец
     * @param string $searchQueryId Номер фразы
     * @return bool true, если была
     */
    #[\Override]
    public function delete(string $userId, string $searchQueryId): bool
    {
        if (($this->queriesById[$searchQueryId]['userId'] ?? null) !== $userId) {
            return false;
        }
        unset($this->queriesById[$searchQueryId]);

        return true;
    }
}
