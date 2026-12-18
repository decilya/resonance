<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Задание на поиск вакансий по одной поисковой фразе (сообщение vacancy.search.request).
 */
final readonly class ParseSearchCommand
{
    /**
     * @param string $searchQueryId Номер поисковой фразы (ключ сообщения)
     * @param string $queryText Текст поисковой фразы
     */
    public function __construct(
        public string $searchQueryId,
        public string $queryText,
    ) {
    }
}
