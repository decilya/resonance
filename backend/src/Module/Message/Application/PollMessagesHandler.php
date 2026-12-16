<?php

declare(strict_types=1);

namespace App\Module\Message\Application;

use App\Module\Message\Domain\IncomingMessage;
use App\Module\Message\Domain\MessageClassifier;
use App\Module\Message\Domain\MessageRepositoryInterface;
use App\Module\Message\Domain\MessageSender;
use App\Module\Message\Domain\MessageType;
use App\Module\Reply\Application\HhSessionStateProviderInterface;
use App\Module\Reply\Application\HhSessionUnavailableException;
use App\Module\Reply\Domain\ReplyStatus;
use App\Shared\Domain\OperatorNotifierInterface;
use App\Shared\Domain\OutboxEvent;
use App\Shared\Domain\OutboxRecorderInterface;
use App\Shared\Domain\SendingPauseInterface;
use App\Shared\Domain\TransactionRunnerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Раз в пять минут проверяет переписку по отправленным откликам (TZ 4.3, п. 6; 8.8):
 * сохраняет новые сообщения без дублей, распознаёт тип, сдвигает состояние отклика
 * и уведомляет владельца. Ответы от имени владельца в первой версии не отправляются.
 */
final class PollMessagesHandler
{
    /**
     * @param TrackedRepliesProviderInterface $trackedReplies Отклики под наблюдением (модуль Reply)
     * @param ConversationStatusUpdaterInterface $statusUpdater Сдвиг состояния отклика (модуль Reply)
     * @param NegotiationsGatewayInterface $negotiations Источник переписки
     * @param MessageRepositoryInterface $messages Хранилище сообщений
     * @param MessageClassifier $ruleClassifier Распознавание по правилам
     * @param AiMessageClassifierInterface $aiClassifier Распознавание моделью при неуверенности правил
     * @param HhSessionStateProviderInterface $sessionState Данные входа владельца (модуль Auth)
     * @param SendingPauseInterface $sendingPause Общая пауза отправки
     * @param OperatorNotifierInterface $operatorNotifier Уведомления владельцу
     * @param OutboxRecorderInterface $outbox Запись исходящих событий
     * @param TransactionRunnerInterface $transactions Граница транзакции
     * @param LoggerInterface $logger Журнал
     */
    public function __construct(
        private readonly TrackedRepliesProviderInterface $trackedReplies,
        private readonly ConversationStatusUpdaterInterface $statusUpdater,
        private readonly NegotiationsGatewayInterface $negotiations,
        private readonly MessageRepositoryInterface $messages,
        private readonly MessageClassifier $ruleClassifier,
        private readonly AiMessageClassifierInterface $aiClassifier,
        private readonly HhSessionStateProviderInterface $sessionState,
        private readonly SendingPauseInterface $sendingPause,
        private readonly OperatorNotifierInterface $operatorNotifier,
        private readonly OutboxRecorderInterface $outbox,
        private readonly TransactionRunnerInterface $transactions,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Проверяет переписку по всем отправленным откликам.
     *
     * @return PollMessagesResult Сколько откликов проверено, сколько новых сообщений, сколько сбоев
     */
    public function pollMessages(): PollMessagesResult
    {
        $checkedReplies = 0;
        $newMessages = 0;
        $failedReplies = 0;

        foreach ($this->trackedReplies->findRepliesToPoll() as $reply) {
            ++$checkedReplies;
            try {
                $storageState = $this->sessionState->storageStateFor($reply->userId);
            } catch (HhSessionUnavailableException) {
                // Без данных входа опрашивать нечем: просим владельца подключиться и ждём.
                $this->pauseAndNotify('hh.ru не подключён или ключ шифрования утерян: подключите hh.ru заново');
                break;
            }
            $fetchResult = $this->negotiations->fetchMessages($storageState, $reply->hhNegotiationId);

            if ($fetchResult->status === NegotiationFetchStatus::AuthExpired || $fetchResult->status === NegotiationFetchStatus::Captcha) {
                // Без входа опрашивать остальных бессмысленно: ставим отправку на паузу и ждём переподключения.
                $this->stopForOwnerAction($fetchResult);
                break;
            }
            if ($fetchResult->status === NegotiationFetchStatus::TemporaryFailure) {
                ++$failedReplies;
                $this->logger->warning('Не удалось получить переписку', ['replyId' => $reply->replyId, 'reason' => $fetchResult->detail]);
                continue;
            }

            foreach ($fetchResult->messages as $negotiationMessage) {
                if ($negotiationMessage->sender !== MessageSender::Applicant && $this->saveAndNotify($reply, $negotiationMessage)) {
                    ++$newMessages;
                }
            }
        }

        return new PollMessagesResult($checkedReplies, $newMessages, $failedReplies);
    }

    /**
     * Сохраняет сообщение, сдвигает отклик, пишет событие и уведомляет владельца.
     *
     * @param TrackedReply $reply Отклик
     * @param NegotiationMessage $negotiationMessage Сообщение работодателя
     * @return bool true, если сообщение новое; false, если уже было сохранено раньше
     */
    private function saveAndNotify(TrackedReply $reply, NegotiationMessage $negotiationMessage): bool
    {
        $classification = $this->ruleClassifier->classify($negotiationMessage->text);
        // Правила не уверены — спрашиваем модель; если и она не уверена, получится «прочее».
        $messageType = $classification->confident ? $classification->type : $this->aiClassifier->classify($negotiationMessage->text);

        $message = new IncomingMessage(
            Uuid::v7()->toRfc4122(),
            $reply->replyId,
            $negotiationMessage->hhMessageId,
            $negotiationMessage->sender,
            $negotiationMessage->text,
            $messageType,
            $negotiationMessage->receivedAt,
        );

        $isNew = $this->transactions->run(function () use ($message, $reply): bool {
            if (!$this->messages->insertIfNew($message)) {
                return false;
            }
            $this->outbox->record(new OutboxEvent(
                'message',
                $message->id,
                'message.received',
                'message.received',
                $message->id,
                ['messageId' => $message->id, 'replyId' => $reply->replyId, 'type' => $message->type->value],
            ));
            $this->statusUpdater->moveTo($reply->replyId, $this->replyStatusAfter($message->type));

            return true;
        });

        if ($isNew) {
            $this->operatorNotifier->notify(sprintf(
                "Новое сообщение по отклику (%s):\n%s\n%s",
                $messageType->label(),
                $message->text,
                $reply->vacancyUrl,
            ));
        }

        return $isNew;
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

    /**
     * Ставит отправку на паузу и просит владельца вмешаться.
     *
     * @param NegotiationFetchResult $fetchResult Неудачный результат (устарел вход или капча)
     * @return void
     */
    private function stopForOwnerAction(NegotiationFetchResult $fetchResult): void
    {
        $ownerMessage = $fetchResult->status === NegotiationFetchStatus::AuthExpired
            ? 'Данные входа в hh.ru устарели: откройте страницу подключения и введите новый код'
            : 'hh.ru показал проверку на робота при чтении переписки';

        $this->pauseAndNotify($ownerMessage);
    }

    /**
     * Ставит отправку на паузу и сообщает владельцу причину.
     *
     * @param string $ownerMessage Сообщение владельцу и причина паузы
     * @return void
     */
    private function pauseAndNotify(string $ownerMessage): void
    {
        $this->sendingPause->pause($ownerMessage);
        $this->operatorNotifier->notify($ownerMessage);
    }
}
