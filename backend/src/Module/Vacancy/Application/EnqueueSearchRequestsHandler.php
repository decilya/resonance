<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

use App\Module\Vacancy\Domain\SearchQueryRepositoryInterface;
use App\Shared\Domain\OutboxEvent;
use App\Shared\Domain\OutboxRecorderInterface;
use App\Shared\Domain\TransactionRunnerInterface;

/**
 * Ставит задания на поиск (TZ 4.3, п. 1): по событию vacancy.search.request на каждую включённую фразу,
 * через outbox одной транзакцией. Сам поиск делает получатель группы vacancy-parser.
 */
final class EnqueueSearchRequestsHandler
{
    /**
     * @param SearchQueryRepositoryInterface $searchQueries Хранилище поисковых фраз
     * @param OutboxRecorderInterface $outbox Запись исходящих событий
     * @param TransactionRunnerInterface $transactions Граница транзакции
     */
    public function __construct(
        private readonly SearchQueryRepositoryInterface $searchQueries,
        private readonly OutboxRecorderInterface $outbox,
        private readonly TransactionRunnerInterface $transactions,
    ) {
    }

    /**
     * Записывает задания на поиск по всем включённым фразам.
     *
     * @return int Сколько заданий поставлено
     */
    public function enqueueSearchRequests(): int
    {
        $activeQueries = $this->searchQueries->findActive();
        if ($activeQueries === []) {
            return 0;
        }

        $this->transactions->run(function () use ($activeQueries): void {
            foreach ($activeQueries as $searchQuery) {
                $this->outbox->record(new OutboxEvent(
                    'search_query',
                    $searchQuery->id,
                    'vacancy.search.request',
                    'vacancy.search.request',
                    $searchQuery->id,
                    ['searchQueryId' => $searchQuery->id, 'queryText' => $searchQuery->queryText],
                ));
            }
        });

        return count($activeQueries);
    }
}
