<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Domain;

/**
 * Поисковая фраза владельца, по которой планировщик регулярно ищет новые вакансии.
 */
final class SearchQuery
{
    /**
     * @param string $id UUID фразы (ключ задания на поиск)
     * @param string $queryText Текст фразы для поиска на hh.ru
     */
    public function __construct(
        public readonly string $id,
        public readonly string $queryText,
    ) {
    }
}
