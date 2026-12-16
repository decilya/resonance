<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Отдаёт страницу списка откликов с подсчётом числа страниц.
 */
final class ListRepliesQueryHandler
{
    /**
     * @param ReplyReadModelInterface $readModel Чтение откликов
     */
    public function __construct(private readonly ReplyReadModelInterface $readModel)
    {
    }

    /**
     * Читает страницу.
     *
     * @param ListRepliesQuery $query Владелец, вкладка и страница
     * @return ReplyListResult Страница списка
     */
    public function listReplies(ListRepliesQuery $query): ReplyListResult
    {
        $page = $this->readModel->list($query->userId, $query->tab, $query->page, $query->perPage);

        return new ReplyListResult($page->items, $query->page, $query->perPage, $page->total, max(1, (int) ceil($page->total / $query->perPage)));
    }
}
