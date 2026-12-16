<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Страница списка откликов с данными для постраничной навигации.
 */
final class ReplyListResult
{
    /**
     * @param list<ReplyListItem> $items Отклики страницы
     * @param int $page Номер страницы
     * @param int $perPage Размер страницы
     * @param int $total Всего откликов под вкладкой
     * @param int $totalPages Всего страниц (не меньше 1)
     */
    public function __construct(
        public readonly array $items,
        public readonly int $page,
        public readonly int $perPage,
        public readonly int $total,
        public readonly int $totalPages,
    ) {
    }
}
