<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Отдаёт переписку по отклику владельца.
 */
final class ListReplyMessagesQueryHandler
{
    /**
     * @param ReplyReadModelInterface $readModel Чтение откликов
     */
    public function __construct(private readonly ReplyReadModelInterface $readModel)
    {
    }

    /**
     * Читает сообщения.
     *
     * @param ListReplyMessagesQuery $query Владелец и отклик
     * @return ListReplyMessagesResult Переписка
     * @throws \OutOfBoundsException Если отклика нет у этого владельца
     */
    public function listMessages(ListReplyMessagesQuery $query): ListReplyMessagesResult
    {
        return new ListReplyMessagesResult($this->readModel->messages($query->userId, $query->replyId));
    }
}
