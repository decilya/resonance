<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

use App\Module\Reply\Domain\PacingSettings;
use App\Module\Reply\Domain\PacingStrategy;
use App\Module\Reply\Domain\ReplyRepositoryInterface;
use App\Module\Reply\Domain\ReplyToSend;
use App\Shared\Domain\OperatorNotifierInterface;
use App\Shared\Domain\OutboxEvent;
use App\Shared\Domain\OutboxRecorderInterface;
use App\Shared\Domain\TransactionRunnerInterface;
use DateTimeImmutable;

/**
 * Фиксирует успешную отправку отклика: состояние, событие reply.sent и сдвиг следующих откликов — одной транзакцией;
 * на мягком пределе суточных откликов уведомляет владельца.
 */
final readonly class SentReplyRecorder
{
    /**
     * @param ReplyRepositoryInterface $replies Хранилище откликов
     * @param PacingStrategy $pacing Случайный промежуток до следующего отклика
     * @param OutboxRecorderInterface $outbox Запись исходящих событий
     * @param TransactionRunnerInterface $transactions Граница транзакции
     * @param OperatorNotifierInterface $operatorNotifier Уведомления владельцу
     * @param int $softDailyLimit Мягкий предел откликов за 24 часа: на нём приходит уведомление «осталось N»
     * @param int $hardDailyLimit Жёсткий предел откликов за 24 часа (тот же, что у окна)
     */
    public function __construct(
        private ReplyRepositoryInterface $replies,
        private PacingStrategy $pacing,
        private OutboxRecorderInterface $outbox,
        private TransactionRunnerInterface $transactions,
        private OperatorNotifierInterface $operatorNotifier,
        private int $softDailyLimit,
        private int $hardDailyLimit,
    ) {
    }

    /**
     * Записывает, что отклик отправлен.
     *
     * @param ReplyToSend $reply Отклик
     * @param PacingSettings $pacingSettings Настройки распределения откликов во времени
     * @param HhReplyOutcome $outcome Исход от hh.ru (номер переписки может отсутствовать: отклик всё равно ушёл)
     * @param ReplyWindowReservation $reservation Занятое место в окне предела
     * @param DateTimeImmutable $now Текущий момент
     * @return SendReplyResult Итог «отправлен»
     */
    public function recordSent(
        ReplyToSend $reply,
        PacingSettings $pacingSettings,
        HhReplyOutcome $outcome,
        ReplyWindowReservation $reservation,
        DateTimeImmutable $now,
    ): SendReplyResult {
        $nextAvailableAt = $now->modify('+' . $this->pacing->chooseGapSeconds($pacingSettings) . ' seconds');

        $this->transactions->run(function () use ($reply, $outcome, $now, $nextAvailableAt): void {
            $this->replies->markSent($reply->replyId, $outcome->negotiationId, $now);
            $this->outbox->record(new OutboxEvent(
                'reply',
                $reply->replyId,
                'reply.sent',
                'reply.sent',
                $reply->replyId,
                ['replyId' => $reply->replyId, 'userId' => $reply->userId, 'negotiationId' => $outcome->negotiationId],
            ));
            $this->replies->delayQueuedUntil($reply->userId, $nextAvailableAt);
        });

        if ($reservation->usedCount === $this->softDailyLimit) {
            $this->operatorNotifier->notify(sprintf('Осталось %d откликов за 24 часа', $this->hardDailyLimit - $this->softDailyLimit));
        }

        return new SendReplyResult(SendReplyOutcome::Sent, 0, 'Отклик отправлен');
    }
}
