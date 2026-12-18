<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Страница списка откликов и общее число под вкладкой.
 */
final readonly class ReplyPage
{
    /**
     * @param list<ReplyListItem> $items Отклики страницы
     * @param int $total Сколько откликов под вкладкой всего
     */
    public function __construct(
        public array $items,
        public int $total,
    ) {
    }
}
