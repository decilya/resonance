<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Vacancy\Application;

use App\Module\Vacancy\Application\AddSearchQueryCommand;
use App\Module\Vacancy\Application\AddSearchQueryHandler;
use App\Module\Vacancy\Application\SearchQueryLimitReachedException;
use PHPUnit\Framework\TestCase;
use Tests\Support\InMemorySearchQueryRepository;

/**
 * Тесты добавления поисковой фразы: нормализация текста, повторное добавление, предел числа фраз.
 */
final class AddSearchQueryHandlerTest extends TestCase
{
    private const string OWNER = 'owner-1';

    /**
     * Лишние пробелы убираются, и «php  symfony» и «php symfony» — одна фраза.
     *
     * @return void
     */
    public function testWhitespaceIsNormalizedAndRepeatedAddIsIdempotent(): void
    {
        $repository = new InMemorySearchQueryRepository();
        $handler = new AddSearchQueryHandler($repository);

        $first = $handler->addSearchQuery(new AddSearchQueryCommand(self::OWNER, "  php \t symfony  "));
        $second = $handler->addSearchQuery(new AddSearchQueryCommand(self::OWNER, 'php symfony'));

        self::assertSame('php symfony', $first->queryText);
        self::assertSame($first->id, $second->id);
        self::assertCount(1, $repository->findActive());
    }

    /**
     * Когда включено предельное число фраз, новая не добавляется.
     *
     * @return void
     */
    public function testLimitStopsNewQueries(): void
    {
        $repository = new InMemorySearchQueryRepository();
        $handler = new AddSearchQueryHandler($repository);
        for ($index = 1; $index <= AddSearchQueryHandler::MAX_ACTIVE_QUERIES; ++$index) {
            $handler->addSearchQuery(new AddSearchQueryCommand(self::OWNER, 'фраза ' . $index));
        }

        $this->expectException(SearchQueryLimitReachedException::class);

        $handler->addSearchQuery(new AddSearchQueryCommand(self::OWNER, 'лишняя'));
    }
}
