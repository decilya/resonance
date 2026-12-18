<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Страница списка откликов с данными для постраничной навигации.
 */
final readonly class ReplyListResult
{
    /**
     * @param list<ReplyListItem> $items Отклики страницы
     * @param int $page Номер страницы
     * @param int $perPage Размер страницы
     * @param int $total Всего откликов под вкладкой
     * @param int $totalPages Всего страниц (не меньше 1)
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
        public int $totalPages,
    ) {
    }
}
