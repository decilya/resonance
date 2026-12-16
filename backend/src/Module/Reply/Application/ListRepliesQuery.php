<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Запрос страницы списка откликов.
 */
final class ListRepliesQuery
{
    /**
     * @param string $userId UUID владельца
     * @param ReplyListTab $tab Вкладка
     * @param int $page Номер страницы с 1
     * @param int $perPage Размер страницы
     */
    public function __construct(
        public readonly string $userId,
        public readonly ReplyListTab $tab,
        public readonly int $page,
        public readonly int $perPage,
    ) {
    }
}
