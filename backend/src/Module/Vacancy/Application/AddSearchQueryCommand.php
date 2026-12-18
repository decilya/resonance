<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Задание добавить поисковую фразу (POST /search-queries).
 */
final class AddSearchQueryCommand
{
    /**
     * @param string $userId UUID владельца
     * @param string $queryText Текст фразы как ввёл владелец
     */
    public function __construct(
        public readonly string $userId,
        public readonly string $queryText,
    ) {
    }
}
