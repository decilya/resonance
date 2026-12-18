<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

use App\Module\Reply\Domain\LimitReason;
use App\Module\Reply\Domain\ReplyRepositoryInterface;
use App\Module\Reply\Domain\ReplyStatus;
use App\Module\Reply\Domain\ReplyToSend;
use App\Shared\Domain\OperatorNotifierInterface;
use App\Shared\Domain\RetrySchedule;
use App\Shared\Domain\SendingPauseInterface;
use DateTimeImmutable;

/**
 * Фиксирует исходы отправки, когда отклик не ушёл (TZ 8.7): повтор на hh.ru, предел hh.ru, остановка отправки,
 * временная неудача. Везде, где место в окне предела было занято, оно возвращается: неотправленный отклик не должен
 * держать место 24 часа.
 */
final readonly class ReplyRefusalRecorder
{
    /** Через сколько секунд вернуться к отклику после отказа самого hh.ru по пределу. */
    private const int HH_LIMIT_RECHECK_SECONDS = 3600;

    /**
     * @param ReplyRepositoryInterface $replies Хранилище откликов
     * @param SlidingReplyWindowInterface $window Скользящее окно суточного предела
     * @param SendingPauseInterface $sendingPause Общая пауза отправки
     * @param OperatorNotifierInterface $operatorNotifier Уведомления владельцу
     * @param RetrySchedule $retrySchedule Паузы повторных попыток после временных неудач
     */
    public function __construct(
        private ReplyRepositoryInterface $replies,
        private SlidingReplyWindowInterface $window,
        private SendingPauseInterface $sendingPause,
        private OperatorNotifierInterface $operatorNotifier,
        private RetrySchedule $retrySchedule,
    ) {
    }

    /**
     * Останавливает отправку до обращения к hh.ru (нет данных входа): пауза, уведомление, состояние «ошибка».
     *
     * @param ReplyToSend $reply Отклик
     * @param string $ownerMessage Сообщение владельцу и причина паузы
     * @return SendReplyResult Итог «остановлено»
     */
    public function recordStoppedBeforeAttempt(ReplyToSend $reply, string $ownerMessage): SendReplyResult
    {
        $this->replies->markStatus($reply->replyId, ReplyStatus::Error, $ownerMessage);
        $this->sendingPause->pause($ownerMessage);
        $this->operatorNotifier->notify($ownerMessage);

        return new SendReplyResult(SendReplyOutcome::Failed, 0, $ownerMessage);
    }

    /**
     * Повторный отклик на ту же вакансию: состояние «повтор», место в окне возвращается.
     *
     * @param ReplyToSend $reply Отклик
     * @param ReplyWindowReservation $reservation Занятое место
     * @param HhReplyOutcome $outcome Исход от hh.ru
     * @return SendReplyResult Итог «повтор»
     */
    public function recordDuplicate(ReplyToSend $reply, ReplyWindowReservation $reservation, HhReplyOutcome $outcome): SendReplyResult
    {
        $this->window->release($reply->userId, $reservation->reservationId);
        $this->replies->markStatus($reply->replyId, ReplyStatus::Duplicate, $outcome->message);

        return new SendReplyResult(SendReplyOutcome::Duplicate, 0, 'Отклик на эту вакансию уже был');
    }

    /**
     * Отказ hh.ru по его собственному пределу: состояние «предел», место возвращается, вернёмся позже.
     *
     * @param ReplyToSend $reply Отклик
     * @param ReplyWindowReservation $reservation Занятое место
     * @param DateTimeImmutable $now Текущий момент
     * @return SendReplyResult Итог «отложено»
     */
    public function recordHhLimit(ReplyToSend $reply, ReplyWindowReservation $reservation, DateTimeImmutable $now): SendReplyResult
    {
        $this->window->release($reply->userId, $reservation->reservationId);
        $this->replies->markLimited($reply->replyId, LimitReason::HhLimit, $now->modify('+' . self::HH_LIMIT_RECHECK_SECONDS . ' seconds'));

        return new SendReplyResult(SendReplyOutcome::Postponed, self::HH_LIMIT_RECHECK_SECONDS, 'hh.ru отказал по своему пределу');
    }

    /**
     * Постоянная неудача (капча, устаревший вход): пауза отправки, уведомление, состояние «ошибка», место возвращается.
     *
     * @param ReplyToSend $reply Отклик
     * @param ReplyWindowReservation $reservation Занятое место
     * @param string $ownerMessage Сообщение владельцу и причина паузы
     * @param HhReplyOutcome $outcome Исход от hh.ru
     * @return SendReplyResult Итог «остановлено»
     */
    public function recordStopped(ReplyToSend $reply, ReplyWindowReservation $reservation, string $ownerMessage, HhReplyOutcome $outcome): SendReplyResult
    {
        $this->window->release($reply->userId, $reservation->reservationId);
        $this->replies->markStatus($reply->replyId, ReplyStatus::Error, $ownerMessage . ($outcome->message === '' ? '' : ': ' . $outcome->message));
        $this->sendingPause->pause($ownerMessage);
        $this->operatorNotifier->notify($ownerMessage);

        return new SendReplyResult(SendReplyOutcome::Failed, 0, $ownerMessage);
    }

    /**
     * Временная неудача: место возвращается. Пока повторы не исчерпаны, отклик остаётся в очереди, а вызывающему
     * сообщается пауза; после последней неудачи отклик получает состояние «ошибка», владелец уведомляется,
     * а сообщение нужно отправить в очередь необработанных.
     *
     * @param ReplyToSend $reply Отклик
     * @param ReplyWindowReservation $reservation Занятое место
     * @param HhReplyOutcome $outcome Исход от hh.ru
     * @param int $attemptNumber Номер только что неудачной попытки, от 1
     * @return SendReplyResult Итог «повторить» либо «в очередь необработанных»
     */
    public function recordTemporaryFailure(ReplyToSend $reply, ReplyWindowReservation $reservation, HhReplyOutcome $outcome, int $attemptNumber): SendReplyResult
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
