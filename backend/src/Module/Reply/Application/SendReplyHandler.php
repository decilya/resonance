<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

use App\Module\Reply\Domain\LimitReason;
use App\Module\Reply\Domain\ReplyRepositoryInterface;
use App\Shared\Domain\ClockInterface;

/**
 * Отправляет отклик на hh.ru с соблюдением ограничений (TZ 4.3, п. 5; 8.7).
 *
 * Порядок: уже обработан ли отклик, проверки шлюза (пауза, расписание, ночь), данные входа, место в окне суточного
 * предела, обращение к hh.ru. Обращение к hh.ru идёт вне транзакции; исход записывают SentReplyRecorder и
 * ReplyRefusalRecorder, каждый одной транзакцией или одним действием.
 */
final readonly class SendReplyHandler
{
    /**
     * @param ReplyRepositoryInterface $replies Хранилище откликов
     * @param ReplySendingGate $gate Проверки до обращения к hh.ru
     * @param HhSessionStateProviderInterface $sessionState Данные входа владельца (из модуля Auth)
     * @param SlidingReplyWindowInterface $window Скользящее окно суточного предела
     * @param HhReplyClientInterface $hhClient Отправка отклика на hh.ru
     * @param SentReplyRecorder $sentRecorder Запись успешной отправки
     * @param ReplyRefusalRecorder $refusalRecorder Запись исходов, когда отклик не ушёл
     * @param ClockInterface $clock Часы
     */
    public function __construct(
        private ReplyRepositoryInterface $replies,
        private ReplySendingGate $gate,
        private HhSessionStateProviderInterface $sessionState,
        private SlidingReplyWindowInterface $window,
        private HhReplyClientInterface $hhClient,
        private SentReplyRecorder $sentRecorder,
        private ReplyRefusalRecorder $refusalRecorder,
        private ClockInterface $clock,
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

        $postponement = $this->gate->postponementFor($reply, $command->pacing, $now);
        if ($postponement->isRequired) {
            return new SendReplyResult(SendReplyOutcome::Postponed, $postponement->delaySeconds, $postponement->reason);
        }

        // Данные входа берём до резервирования места в окне: если их нет, место не должно оказаться занятым.
        try {
            $storageState = $this->sessionState->storageStateFor($reply->userId);
        } catch (HhSessionUnavailableException) {
            return $this->refusalRecorder->recordStoppedBeforeAttempt($reply, 'hh.ru не подключён или ключ шифрования утерян: подключите hh.ru заново');
        }

        $reservation = $this->window->reserve($reply->userId, $now);
        if (!$reservation->granted) {
            $this->replies->markLimited($reply->replyId, LimitReason::DailyWindow, $now->modify('+' . $reservation->secondsUntilFree . ' seconds'));

            return new SendReplyResult(SendReplyOutcome::Postponed, $reservation->secondsUntilFree, 'Суточный предел откликов');
        }

        $outcome = $this->hhClient->send(new HhReplyRequest($storageState, $reply->vacancyUrl, $reply->letterText, $reply->hhResumeId));

        return match ($outcome->status) {
            HhReplyStatus::Sent => $this->sentRecorder->recordSent($reply, $command->pacing, $outcome, $reservation, $now),
            HhReplyStatus::Duplicate => $this->refusalRecorder->recordDuplicate($reply, $reservation, $outcome),
            HhReplyStatus::LimitReached => $this->refusalRecorder->recordHhLimit($reply, $reservation, $now),
            HhReplyStatus::Captcha => $this->refusalRecorder->recordStopped($reply, $reservation, 'hh.ru показал проверку на робота', $outcome),
            HhReplyStatus::AuthExpired => $this->refusalRecorder->recordStopped($reply, $reservation, 'Данные входа в hh.ru устарели: откройте страницу подключения и введите новый код', $outcome),
            HhReplyStatus::TemporaryFailure => $this->refusalRecorder->recordTemporaryFailure($reply, $reservation, $outcome, $command->attemptNumber),
        };
    }
}
