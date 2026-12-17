<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Vacancy\Application;

use App\Module\Vacancy\Application\EnqueueSearchRequestsHandler;
use App\Module\Vacancy\Domain\SearchQuery;
use PHPUnit\Framework\TestCase;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Support\InMemorySearchQueryRepository;
use Tests\Support\RecordingOutboxRecorder;

/**
 * Тесты постановки заданий на поиск: по событию на каждую активную фразу, ключ — номер фразы.
 */
final class EnqueueSearchRequestsHandlerTest extends TestCase
{
    /**
     * По каждой активной фразе пишется событие vacancy.search.request с номером и текстом фразы.
     *
     * @return void
     */
    public function testEventIsRecordedForEveryActiveQuery(): void
    {
        $outbox = new RecordingOutboxRecorder();
        $handler = new EnqueueSearchRequestsHandler(
            new InMemorySearchQueryRepository([new SearchQuery('q-1', 'php symfony'), new SearchQuery('q-2', 'backend kafka')]),
            $outbox,
            new ImmediateTransactionRunner(),
        );

        $queuedCount = $handler->enqueueSearchRequests();

        self::assertSame(2, $queuedCount);
        self::assertCount(2, $outbox->events);
        self::assertSame('vacancy.search.request', $outbox->events[0]->topic);
        self::assertSame('q-1', $outbox->events[0]->messageKey);
        self::assertSame(['searchQueryId' => 'q-1', 'queryText' => 'php symfony'], $outbox->events[0]->payload);
    }

    /**
     * Нет активных фраз — нет событий.
     *
     * @return void
     */
    public function testNothingIsRecordedWithoutQueries(): void
    {
        $outbox = new RecordingOutboxRecorder();
        $handler = new EnqueueSearchRequestsHandler(new InMemorySearchQueryRepository([]), $outbox, new ImmediateTransactionRunner());

        self::assertSame(0, $handler->enqueueSearchRequests());
        self::assertSame([], $outbox->events);
    }
}
