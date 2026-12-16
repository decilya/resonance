<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

use App\Module\Reply\Domain\LetterFeedbackRepositoryInterface;
use App\Module\Reply\Domain\ReplyRepositoryInterface;
use OutOfBoundsException;

/**
 * Помечает письмо отклика плохим: текст попадает в набор эталонов для ночного прогона (TZ 8.6.7).
 */
final class MarkBadLetterHandler
{
    /**
     * @param ReplyRepositoryInterface $replies Хранилище откликов
     * @param LetterFeedbackRepositoryInterface $feedback Пометки писем
     */
    public function __construct(
        private readonly ReplyRepositoryInterface $replies,
        private readonly LetterFeedbackRepositoryInterface $feedback,
    ) {
    }

    /**
     * Записывает пометку.
     *
     * @param MarkBadLetterCommand $command Владелец и отклик
     * @return MarkBadLetterResult Отклик, чьё письмо помечено
     * @throws OutOfBoundsException Если отклика нет у этого владельца
     */
    public function markBadLetter(MarkBadLetterCommand $command): MarkBadLetterResult
    {
        $reply = $this->replies->getToSend($command->replyId);
        if ($reply->userId !== $command->userId) {
            throw new OutOfBoundsException(sprintf('Отклик %s не найден', $command->replyId));
        }

        $this->feedback->recordBadLetter($command->userId, $reply->replyId, $reply->letterText);

        return new MarkBadLetterResult($reply->replyId);
    }
}
