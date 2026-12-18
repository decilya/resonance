<?php

declare(strict_types=1);

namespace App\Module\Message\Application;

use App\Module\Message\Domain\IncomingMessage;
use App\Module\Message\Domain\MessageRepositoryInterface;
use App\Module\Message\Domain\MessageType;
use App\Module\Reply\Domain\ReplyStatus;
use App\Shared\Domain\OutboxEvent;
use App\Shared\Domain\OutboxRecorderInterface;
use App\Shared\Domain\TransactionRunnerInterface;

/**
 * Сохраняет входящее сообщение, пишет событие message.received и сдвигает состояние отклика одной транзакцией.
 * Повторное сохранение того же сообщения (уникальный ключ по номеру на hh.ru) ничего не меняет.
 */
final readonly class IncomingMessageRecorder
{
    /**
     * @param MessageRepositoryInterface $messages Хранилище сообщений
     * @param ConversationStatusUpdaterInterface $statusUpdater Сдвиг состояния отклика (модуль Reply)
     * @param OutboxRecorderInterface $outbox Запись исходящих событий
     * @param TransactionRunnerInterface $transactions Граница транзакции
     */
    public function __construct(
        private MessageRepositoryInterface $messages,
        private ConversationStatusUpdaterInterface $statusUpdater,
        private OutboxRecorderInterface $outbox,
        private TransactionRunnerInterface $transactions,
    ) {
    }

    /**
     * Сохраняет сообщение, если его ещё не было.
     *
     * @param IncomingMessage $message Сообщение работодателя
     * @param string $replyId UUID отклика, к которому относится сообщение
     * @return bool true, если сообщение новое; false, если уже было сохранено раньше
     */
    public function recordIfNew(IncomingMessage $message, string $replyId): bool
    {
        return $this->transactions->run(function () use ($message, $replyId): bool {
            if (!$this->messages->insertIfNew($message)) {
                return false;
            }
            $this->outbox->record(new OutboxEvent(
                'message',
                $message->id,
                'message.received',
                'message.received',
                $message->id,
                ['messageId' => $message->id, 'replyId' => $replyId, 'type' => $message->type->value],
            ));
            $this->statusUpdater->moveTo($replyId, $this->replyStatusAfter($message->type));

            return true;
        });
    }

    /**
     * Состояние отклика после сообщения указанного типа: приглашение и отказ — свои, остальное — «пишут».
     *
     * @param MessageType $messageType Тип сообщения
     * @return ReplyStatus Новое состояние отклика
     */
    private function replyStatusAfter(MessageType $messageType): ReplyStatus
    {
        return match ($messageType) {
            MessageType::Invitation => ReplyStatus::Invitation,
            MessageType::Rejection => ReplyStatus::Rejected,
            default => ReplyStatus::Writing,
        };
    }
}
