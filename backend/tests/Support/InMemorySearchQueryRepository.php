<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Vacancy\Domain\SearchQuery;
use App\Module\Vacancy\Domain\SearchQueryRepositoryInterface;

/**
 * Хранилище поисковых фраз в памяти для тестов: отдаёт заданные активные фразы.
 */
final class InMemorySearchQueryRepository implements SearchQueryRepositoryInterface
{
    /**
     * @param list<SearchQuery> $activeQueries Активные фразы
     */
    public function __construct(private readonly array $activeQueries)
    {
    }

    /**
     * Отдаёт заданные фразы.
     *
     * @return list<SearchQuery> Активные фразы
     */
    #[\Override]
    public function findActive(): array
    {
        return $this->activeQueries;
    }
}
