<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

use App\Module\Reply\Domain\LimitReason;
use App\Module\Reply\Domain\PacingStrategy;
use App\Module\Reply\Domain\ReplyRepositoryInterface;
use App\Module\Reply\Domain\ReplyStatus;
use App\Module\Reply\Domain\ReplyToSend;
use App\Shared\Domain\ClockInterface;
use App\Shared\Domain\OperatorNotifierInterface;
use App\Shared\Domain\OutboxEvent;
use App\Shared\Domain\OutboxRecorderInterface;
use App\Shared\Domain\RetrySchedule;
use App\Shared\Domain\SendingPauseInterface;
use App\Shared\Domain\TransactionRunnerInterface;

/**
 * Отправляет отклик на hh.ru с соблюдением ограничений (TZ 4.3, п. 5; 8.7).
 *
 * Порядок проверок до обращения к hh.ru: уже обработан ли отклик, не стоит ли отправка на паузе,
 * не рано ли по расписанию, не ночь ли, не исчерпан ли суточный предел. Обращение к hh.ru идёт
 * вне транзакции; результат и событие reply.sent сохраняются одной транзакцией.
 */
final class SendReplyHandler
{
    /** Через сколько секунд вернуться к отклику, пока отправка на паузе (ждём переподключения). */
    private const PAUSED_RECHECK_SECONDS = 300;

    /** Через сколько секунд вернуться к отклику после отказа самого hh.ru по пределу. */
    private const HH_LIMIT_RECHECK_SECONDS = 3600;

    /**
     * @param ReplyRepositoryInterface $replies Хранилище откликов
     * @param HhReplyClientInterface $hhClient Отправка отклика на hh.ru
     * @param SlidingReplyWindowInterface $window Скользящее окно суточного предела
     * @param PacingStrategy $pacing Ночная пауза и случайный промежуток
     * @param HhSessionStateProviderInterface $sessionState Данные входа владельца (из модуля Auth)
     * @param SendingPauseInterface $sendingPause Общая пауза отправки
     * @param OperatorNotifierInterface $operatorNotifier Уведомления владельцу
     * @param OutboxRecorderInterface $outbox Запись исходящих событий
     * @param TransactionRunnerInterface $transactions Граница транзакции
     * @param ClockInterface $clock Часы
     * @param RetrySchedule $retrySchedule Паузы повторных попыток после временных неудач
     * @param int $softDailyLimit Мягкий предел откликов за 24 часа: на нём приходит уведомление «осталось N»
     * @param int $hardDailyLimit Жёсткий предел откликов за 24 часа (тот же, что у окна): отправка ждёт освобождения места
     */
    public function __construct(
        private readonly ReplyRepositoryInterface $replies,
        private readonly HhReplyClientInterface $hhClient,
        private readonly SlidingReplyWindowInterface $window,
        private readonly PacingStrategy $pacing,
        private readonly HhSessionStateProviderInterface $sessionState,
        private readonly SendingPauseInterface $sendingPause,
        private readonly OperatorNotifierInterface $operatorNotifier,
        private readonly OutboxRecorderInterface $outbox,
        private readonly TransactionRunnerInterface $transactions,
        private readonly ClockInterface $clock,
        private readonly RetrySchedule $retrySchedule,
        private readonly int $softDailyLimit,
        private readonly int $hardDailyLimit,
    ) {
    }

    /**
     * Обрабатывает задание на отправку одного отклика.
     *
     * @param SendReplyCommand $command Отклик и настройки распределения во времени
     * @return SendReplyResult Итог: отправлен, отложен, повторить или остановлен
     */
    public function sendReply(SendReplyCommand $command): SendReplyResult
    {
        $reply = $this->replies->getToSend($command->replyId);
        $now = $this->clock->now();

        // Повторная доставка сообщения: отклик уже ушёл или обработан — второй раз не отправляем.
        if (!$reply->status->canBeSent()) {
            return new SendReplyResult(SendReplyOutcome::AlreadyProcessed, 0, 'Отклик уже обработан: ' . $reply->status->value);
        }

        $postponement = $this->postponementBeforeSending($reply, $command, $now);
        if ($postponement !== null) {
            return $postponement;
        }

        // Данные входа берём до резервирования места в окне: если их нет, место не должно оказаться занятым.
        try {
            $storageState = $this->sessionState->storageStateFor($reply->userId);
        } catch (HhSessionUnavailableException) {
            return $this->stopWithoutAttempt($reply, 'hh.ru не подключён или ключ шифрования утерян: подключите hh.ru заново');
        }

        $reservation = $this->window->reserve($reply->userId, $now);
        if (!$reservation->granted) {
            $this->replies->markLimited($reply->replyId, LimitReason::DailyWindow, $now->modify('+' . $reservation->secondsUntilFree . ' seconds'));

            return new SendReplyResult(SendReplyOutcome::Postponed, $reservation->secondsUntilFree, 'Суточный предел откликов');
        }

        $outcome = $this->hhClient->send(new HhReplyRequest(
            $storageState,
            $reply->vacancyUrl,
            $reply->letterText,
            $reply->hhResumeId,
        ));

        return match ($outcome->status) {
            HhReplyStatus::Sent => $this->completeSent($reply, $command, $outcome, $reservation, $now),
            HhReplyStatus::Duplicate => $this->completeDuplicate($reply, $reservation, $outcome),
            HhReplyStatus::LimitReached => $this->completeHhLimit($reply, $reservation, $outcome),
            HhReplyStatus::Captcha => $this->stopSending($reply, $reservation, 'hh.ru показал проверку на робота', $outcome),
            HhReplyStatus::AuthExpired => $this->stopSending($reply, $reservation, 'Данные входа в hh.ru устарели: откройте страницу подключения и введите новый код', $outcome),
            HhReplyStatus::TemporaryFailure => $this->completeTemporaryFailure($reply, $reservation, $outcome, $command->attemptNumber),
        };
    }

    /**
     * Останавливает отправку до обращения к hh.ru (нет данных входа): пауза, уведомление, состояние «ошибка».
     *
     * @param ReplyToSend $reply Отклик
     * @param string $ownerMessage Сообщение владельцу и причина паузы
     * @return SendReplyResult Итог «остановлено»
     */
    private function stopWithoutAttempt(ReplyToSend $reply, string $ownerMessage): SendReplyResult
    {
        $this->replies->markStatus($reply->replyId, ReplyStatus::Error, $ownerMessage);
        $this->sendingPause->pause($ownerMessage);
        $this->operatorNotifier->notify($ownerMessage);

        return new SendReplyResult(SendReplyOutcome::Failed, 0, $ownerMessage);
    }

    /**
     * Проверяет, не нужно ли отложить отправку до обращения к окну и hh.ru.
     *
     * @param ReplyToSend $reply Отклик
     * @param SendReplyCommand $command Задание с настройками
     * @param \DateTimeImmutable $now Текущий момент
     * @return SendReplyResult|null Отсрочка, если отправлять рано; null — можно идти дальше
     *                              (внутреннее «проверок нет», наружу из обработчика не уходит)
     */
    private function postponementBeforeSending(ReplyToSend $reply, SendReplyCommand $command, \DateTimeImmutable $now): ?SendReplyResult
    {
        if ($this->sendingPause->isPaused()) {
            return new SendReplyResult(SendReplyOutcome::Postponed, self::PAUSED_RECHECK_SECONDS, 'Отправка на паузе');
        }
        if ($reply->availableAt > $now) {
            return new SendReplyResult(SendReplyOutcome::Postponed, $reply->availableAt->getTimestamp() - $now->getTimestamp(), 'Промежуток между откликами');
        }
        if ($this->pacing->isNightPause($now, $command->pacing->nightPauseEnabled)) {
            return new SendReplyResult(SendReplyOutcome::Postponed, $this->pacing->secondsUntilMorning($now), 'Ночная пауза');
        }

        return null;
    }

    /**
     * Фиксирует успех: состояние, событие и сдвиг следующих откликов — одной транзакцией.
     *
     * @param ReplyToSend $reply Отклик
     * @param SendReplyCommand $command Задание с настройками
     * @param HhReplyOutcome $outcome Исход от hh.ru
     * @param ReplyWindowReservation $reservation Занятое место в окне
     * @param \DateTimeImmutable $now Текущий момент
     * @return SendReplyResult Итог «отправлен»
     */
    private function completeSent(
        ReplyToSend $reply,
        SendReplyCommand $command,
        HhReplyOutcome $outcome,
        ReplyWindowReservation $reservation,
        \DateTimeImmutable $now,
    ): SendReplyResult {
        // Номер переписки может отсутствовать: отклик всё равно ушёл, и повторять его нельзя.
        $negotiationId = $outcome->negotiationId;
        $nextAvailableAt = $now->modify('+' . $this->pacing->chooseGapSeconds($command->pacing) . ' seconds');

        $this->transactions->run(function () use ($reply, $negotiationId, $now, $nextAvailableAt): void {
            $this->replies->markSent($reply->replyId, $negotiationId, $now);
            $this->outbox->record(new OutboxEvent(
                'reply',
                $reply->replyId,
                'reply.sent',
                'reply.sent',
                $reply->replyId,
                ['replyId' => $reply->replyId, 'userId' => $reply->userId, 'negotiationId' => $negotiationId],
            ));
            $this->replies->delayQueuedUntil($reply->userId, $nextAvailableAt);
        });

        if ($reservation->usedCount === $this->softDailyLimit) {
            $this->operatorNotifier->notify(sprintf('Осталось %d откликов за 24 часа', $this->hardDailyLimit - $this->softDailyLimit));
        }

        return new SendReplyResult(SendReplyOutcome::Sent, 0, 'Отклик отправлен');
    }

    /**
     * Повторный отклик на ту же вакансию: помечаем «повтор» и возвращаем место в окне.
     *
     * @param ReplyToSend $reply Отклик
     * @param ReplyWindowReservation $reservation Занятое место
     * @param HhReplyOutcome $outcome Исход от hh.ru
     * @return SendReplyResult Итог «повтор»
     */
    private function completeDuplicate(ReplyToSend $reply, ReplyWindowReservation $reservation, HhReplyOutcome $outcome): SendReplyResult
    {
        $this->window->release($reply->userId, $reservation->reservationId);
        $this->replies->markStatus($reply->replyId, ReplyStatus::Duplicate, $outcome->message);

        return new SendReplyResult(SendReplyOutcome::Duplicate, 0, 'Отклик на эту вакансию уже был');
    }

    /**
     * Отказ hh.ru по его собственному пределу: состояние «предел», место в окне возвращается
     * (отклик не ушёл, а занятое место иначе висело бы 24 часа), вернёмся позже.
     *
     * @param ReplyToSend $reply Отклик
     * @param ReplyWindowReservation $reservation Занятое место (возвращается)
     * @param HhReplyOutcome $outcome Исход от hh.ru
     * @return SendReplyResult Итог «отложено»
     */
    private function completeHhLimit(ReplyToSend $reply, ReplyWindowReservation $reservation, HhReplyOutcome $outcome): SendReplyResult
    {
        $this->window->release($reply->userId, $reservation->reservationId);
        $this->replies->markLimited($reply->replyId, LimitReason::HhLimit, $this->clock->now()->modify('+' . self::HH_LIMIT_RECHECK_SECONDS . ' seconds'));

        return new SendReplyResult(SendReplyOutcome::Postponed, self::HH_LIMIT_RECHECK_SECONDS, 'hh.ru отказал по своему пределу');
    }

    /**
     * Постоянная неудача (капча, устаревший вход): пауза отправки, уведомление, состояние «ошибка».
     *
     * @param ReplyToSend $reply Отклик
     * @param ReplyWindowReservation $reservation Занятое место (возвращается)
     * @param string $ownerMessage Сообщение владельцу и причина паузы
     * @param HhReplyOutcome $outcome Исход от hh.ru
     * @return SendReplyResult Итог «остановлено»
     */
    private function stopSending(ReplyToSend $reply, ReplyWindowReservation $reservation, string $ownerMessage, HhReplyOutcome $outcome): SendReplyResult
    {
        $this->window->release($reply->userId, $reservation->reservationId);
        $this->replies->markStatus($reply->replyId, ReplyStatus::Error, $ownerMessage . ($outcome->message === '' ? '' : ': ' . $outcome->message));
        $this->sendingPause->pause($ownerMessage);
        $this->operatorNotifier->notify($ownerMessage);

        return new SendReplyResult(SendReplyOutcome::Failed, 0, $ownerMessage);
    }

    /**
     * Временная неудача: место в окне возвращается. Пока повторы не исчерпаны, отклик остаётся в очереди
     * и вызывающему сообщается пауза до повтора; после последней неудачи отклик получает состояние «ошибка»,
     * владелец уведомляется, а сообщение нужно отправить в очередь необработанных.
     *
     * @param ReplyToSend $reply Отклик
     * @param ReplyWindowReservation $reservation Занятое место (возвращается)
     * @param HhReplyOutcome $outcome Исход от hh.ru
     * @param int $attemptNumber Номер только что неудачной попытки, от 1
     * @return SendReplyResult Итог «повторить» либо «в очередь необработанных»
     */
    private function completeTemporaryFailure(ReplyToSend $reply, ReplyWindowReservation $reservation, HhReplyOutcome $outcome, int $attemptNumber): SendReplyResult
    {
        $this->window->release($reply->userId, $reservation->reservationId);

        if ($this->retrySchedule->hasRetryLeft($attemptNumber)) {
            return new SendReplyResult(SendReplyOutcome::RetryLater, $this->retrySchedule->delayAfterFailure($attemptNumber), $outcome->message);
        }

        $failureText = sprintf('Повторы исчерпаны после %d попыток: %s', $attemptNumber, $outcome->message);
        $this->replies->markStatus($reply->replyId, ReplyStatus::Error, $failureText);
        $this->operatorNotifier->notify(sprintf('Отклик %s не отправлен: %s', $reply->replyId, $failureText));

        return new SendReplyResult(SendReplyOutcome::DeadLettered, 0, $failureText);
    }
}
