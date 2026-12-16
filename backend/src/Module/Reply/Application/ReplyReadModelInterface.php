<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Чтение откликов и их переписки для интерфейса.
 */
interface ReplyReadModelInterface
{
    /**
     * Страница списка откликов, свежие первыми.
     *
     * @param string $userId UUID владельца
     * @param ReplyListTab $tab Вкладка
     * @param int $page Номер страницы с 1
     * @param int $perPage Размер страницы
     * @return ReplyPage Отклики страницы и общее число
     */
    public function list(string $userId, ReplyListTab $tab, int $page, int $perPage): ReplyPage;

    /**
     * Сообщения переписки по отклику, старые первыми.
     *
     * @param string $userId UUID владельца
     * @param string $replyId UUID отклика
     * @return list<ReplyMessageView> Сообщения
     * @throws \OutOfBoundsException Если отклика нет у этого владельца
     */
    public function messages(string $userId, string $replyId): array;
}
