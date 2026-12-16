<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

use RuntimeException;

/**
 * Слишком много запросов к hh.ru: нужно выдержать паузу и не подтверждать сообщение (TZ 8.3.5).
 */
final class HhRateLimitedException extends RuntimeException
{
    /**
     * @param int $retryAfterSeconds Сколько секунд подождать до следующей попытки
     */
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct(sprintf('Слишком много запросов к hh.ru, повторить через %d с', $retryAfterSeconds));
    }
}
