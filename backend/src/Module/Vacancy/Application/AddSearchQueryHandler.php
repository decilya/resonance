<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

use App\Module\Vacancy\Domain\SearchQuery;
use App\Module\Vacancy\Domain\SearchQueryRepositoryInterface;

/**
 * Добавляет поисковую фразу: приводит текст к единому виду (лишние пробелы убираются, чтобы «php  symfony» и «php symfony»
 * не стали двумя фразами) и не даёт включить больше предельного числа фраз.
 */
final class AddSearchQueryHandler
{
    /** Наибольшее число включённых фраз: каждая обходится раз в 5 минут до трёх страниц выдачи. */
    public const int MAX_ACTIVE_QUERIES = 20;

    /**
     * @param SearchQueryRepositoryInterface $searchQueries Хранилище поисковых фраз
     */
    public function __construct(private readonly SearchQueryRepositoryInterface $searchQueries)
    {
    }

    /**
     * Добавляет фразу.
     *
     * @param AddSearchQueryCommand $command Владелец и текст фразы
     * @return SearchQuery Добавленная (или уже существовавшая) фраза
     * @throws SearchQueryLimitReachedException Если включено предельное число фраз
     */
    public function addSearchQuery(AddSearchQueryCommand $command): SearchQuery
    {
        if ($this->searchQueries->countActive($command->userId) >= self::MAX_ACTIVE_QUERIES) {
            throw new SearchQueryLimitReachedException(self::MAX_ACTIVE_QUERIES);
        }

        return $this->searchQueries->add($command->userId, trim((string) preg_replace('/\s+/u', ' ', $command->queryText)));
    }
}
