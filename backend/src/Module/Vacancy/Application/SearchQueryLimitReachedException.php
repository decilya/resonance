<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

use RuntimeException;

/**
 * Включённых поисковых фраз уже предельное число: каждая фраза обходится каждые 5 минут, и лишние запросы к hh.ru опасны.
 */
final class SearchQueryLimitReachedException extends RuntimeException
{
    /**
     * @param int $maxQueries Наибольшее число включённых фраз
     */
    public function __construct(public readonly int $maxQueries)
    {
        parent::__construct(sprintf('Нельзя включить больше %d поисковых фраз', $maxQueries));
    }
}
