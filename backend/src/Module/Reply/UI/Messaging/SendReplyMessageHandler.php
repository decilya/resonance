<?php

declare(strict_types=1);

namespace App\Module\Reply\UI\Messaging;

use App\Module\Reply\Application\SendReplyCommand;
use App\Module\Reply\Application\SendReplyHandler;
use App\Module\Reply\Application\SendReplyOutcome;
use App\Module\Reply\Domain\PacingSettingsRepositoryInterface;
use App\Shared\Application\Messaging\ConsumeOutcome;
use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Application\Messaging\MalformedMessageException;
use App\Shared\Application\Messaging\MessageHandlerInterface;
use OutOfBoundsException;

/**
 * Адаптер сообщения letter.generated: отправляет отклик на hh.ru и сопоставляет итог с исходом сообщения.
 * Номер попытки берётся из заголовка: так расписание повторов знает, когда они закончились.
 */
final class SendReplyMessageHandler implements MessageHandlerInterface
{
    /**
     * @param SendReplyHandler $sendReply Обработчик отправки отклика
     * @param PacingSettingsRepositoryInterface $pacingSettings Настройки распределения откликов во времени
     */
    public function __construct(
        private readonly SendReplyHandler $sendReply,
        private readonly PacingSettingsRepositoryInterface $pacingSettings,
    ) {
    }

    /**
     * Топик готовых писем.
     *
     * @return string Имя топика
     */
    #[\Override]
    public function topic(): string
    {
        return 'letter.generated';
    }

    /**
     * Отправляет отклик. Отправлено, уже обработано и повтор — готово; отсрочка — отложить; временная неудача — повтор;
     * исчерпанные повторы и остановка отправки — очередь необработанных.
     *
     * @param InboundMessage $message Сообщение с номером отклика и владельцем
     * @return ConsumeOutcome Что делать с сообщением
     * @throws MalformedMessageException Если в сообщении нет номера отклика или владельца
     */
    #[\Override]
    public function handle(InboundMessage $message): ConsumeOutcome
    {
        $replyId = $message->requireString('replyId');
        $command = new SendReplyCommand($replyId, $this->pacingSettings->get($message->requireString('userId')), $message->attempt());

        try {
            $sendResult = $this->sendReply->sendReply($command);
        } catch (OutOfBoundsException $missingReply) {
            return ConsumeOutcome::deadLetter($missingReply->getMessage());
        }

        return match ($sendResult->outcome) {
            SendReplyOutcome::Sent, SendReplyOutcome::AlreadyProcessed, SendReplyOutcome::Duplicate => ConsumeOutcome::done(),
            SendReplyOutcome::Postponed => ConsumeOutcome::postpone($sendResult->detail, $sendResult->delaySeconds),
            SendReplyOutcome::RetryLater => ConsumeOutcome::retry($sendResult->detail, $sendResult->delaySeconds),
            SendReplyOutcome::DeadLettered, SendReplyOutcome::Failed => ConsumeOutcome::deadLetter($sendResult->detail),
        };
    }
}
