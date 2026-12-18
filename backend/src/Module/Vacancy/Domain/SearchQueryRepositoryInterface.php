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

    /**
     * Сколько включённых фраз у владельца.
     *
     * @param string $userId UUID владельца
     * @return int Число включённых фраз
     */
    public function countActive(string $userId): int;

    /**
     * Добавляет фразу либо включает уже существовавшую (повторное добавление безопасно: уникальность — в базе).
     *
     * @param string $userId UUID владельца
     * @param string $queryText Нормализованный текст фразы
     * @return SearchQuery Фраза (новая или существовавшая)
     */
    public function add(string $userId, string $queryText): SearchQuery;

    /**
     * Удаляет фразу владельца.
     *
     * @param string $userId UUID владельца
     * @param string $searchQueryId UUID фразы
     * @return bool true, если фраза была и удалена; false, если такой фразы у владельца нет
     */
    public function delete(string $userId, string $searchQueryId): bool;
}
