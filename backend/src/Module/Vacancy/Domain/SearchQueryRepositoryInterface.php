<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Domain;

/**
 * Хранилище поисковых фраз.
 */
interface SearchQueryRepositoryInterface
{
    /**
     * Включённые фразы в порядке добавления.
     *
     * @return list<SearchQuery> Фразы, по которым нужно искать
     */
    public function findActive(): array;
}
