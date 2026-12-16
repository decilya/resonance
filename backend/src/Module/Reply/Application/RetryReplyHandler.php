<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

use App\Module\Reply\Domain\ReplyRepositoryInterface;
use App\Shared\Domain\OutboxEvent;
use App\Shared\Domain\OutboxRecorderInterface;
use App\Shared\Domain\TransactionRunnerInterface;
use OutOfBoundsException;

/**
 * Повторяет отклик вручную (TZ 8.11): только из «ошибка» и «предел». Возвращает отклик в очередь
 * и записывает событие letter.generated — так отправка запускается тем же путём, что и в первый раз.
 */
final class RetryReplyHandler
{
    /**
     * @param ReplyRepositoryInterface $replies Хранилище откликов
     * @param OutboxRecorderInterface $outbox Запись исходящих событий
     * @param TransactionRunnerInterface $transactions Граница транзакции
     */
    public function __construct(
        private readonly ReplyRepositoryInterface $replies,
        private readonly OutboxRecorderInterface $outbox,
        private readonly TransactionRunnerInterface $transactions,
    ) {
    }

    /**
     * Повторяет отклик.
     *
     * @param RetryReplyCommand $command Владелец и отклик
     * @return RetryReplyResult Возвращён в очередь либо повтор недопустим
     * @throws OutOfBoundsException Если отклика нет у этого владельца
     */
    public function retryReply(RetryReplyCommand $command): RetryReplyResult
    {
        $reply = $this->replies->getToSend($command->replyId);
        if ($reply->userId !== $command->userId) {
            // Чужой отклик не раскрываем: для владельца его просто нет.
            throw new OutOfBoundsException(sprintf('Отклик %s не найден', $command->replyId));
        }
        if (!$reply->status->canBeRetriedManually()) {
            return new RetryReplyResult(RetryReplyStatus::NotRetryable);
        }

        $this->transactions->run(function () use ($reply): void {
            $this->replies->requeue($reply->replyId);
            $this->outbox->record(new OutboxEvent(
                'reply',
                $reply->replyId,
                'letter.generated',
                'letter.generated',
                $reply->replyId,
                ['replyId' => $reply->replyId, 'userId' => $reply->userId],
            ));
        });

        return new RetryReplyResult(RetryReplyStatus::Requeued);
    }
}
