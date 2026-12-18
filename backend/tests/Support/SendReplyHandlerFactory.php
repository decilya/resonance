<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Reply\Application\HhReplyClientInterface;
use App\Module\Reply\Application\HhSessionStateProviderInterface;
use App\Module\Reply\Application\ReplyRefusalRecorder;
use App\Module\Reply\Application\ReplySendingGate;
use App\Module\Reply\Application\SendReplyHandler;
use App\Module\Reply\Application\SentReplyRecorder;
use App\Module\Reply\Application\SlidingReplyWindowInterface;
use App\Module\Reply\Domain\PacingStrategy;
use App\Module\Reply\Domain\ReplyRepositoryInterface;
use App\Shared\Domain\ClockInterface;
use App\Shared\Domain\OperatorNotifierInterface;
use App\Shared\Domain\OutboxRecorderInterface;
use App\Shared\Domain\RetrySchedule;
use App\Shared\Domain\SendingPauseInterface;
use App\Shared\Domain\TransactionRunnerInterface;

/**
 * Собирает обработчик отправки отклика вместе со шлюзом и записывающими классами: тестам нужен готовый обработчик,
 * а не знание о том, из каких частей он состоит.
 */
final class SendReplyHandlerFactory
{
    /**
     * Собирает обработчик из границ, которые тест подменяет.
     *
     * @param ReplyRepositoryInterface $replies Хранилище откликов
     * @param HhReplyClientInterface $hhClient Заготовка hh.ru
     * @param SlidingReplyWindowInterface $window Окно предела
     * @param PacingStrategy $pacing Ночная пауза и промежутки
     * @param HhSessionStateProviderInterface $sessionState Данные входа
     * @param SendingPauseInterface $sendingPause Пауза отправки
     * @param OperatorNotifierInterface $operatorNotifier Уведомления
     * @param OutboxRecorderInterface $outbox Запись событий
     * @param TransactionRunnerInterface $transactions Граница транзакции
     * @param ClockInterface $clock Часы
     * @param RetrySchedule $retrySchedule Паузы повторов
     * @param int $softDailyLimit Мягкий предел
     * @param int $hardDailyLimit Жёсткий предел
     * @return SendReplyHandler Готовый обработчик
     */
    public static function create(
        ReplyRepositoryInterface $replies,
        HhReplyClientInterface $hhClient,
        SlidingReplyWindowInterface $window,
        PacingStrategy $pacing,
        HhSessionStateProviderInterface $sessionState,
        SendingPauseInterface $sendingPause,
        OperatorNotifierInterface $operatorNotifier,
        OutboxRecorderInterface $outbox,
        TransactionRunnerInterface $transactions,
        ClockInterface $clock,
        RetrySchedule $retrySchedule,
        int $softDailyLimit,
        int $hardDailyLimit,
    ): SendReplyHandler {
        return new SendReplyHandler(
            $replies,
            new ReplySendingGate($sendingPause, $pacing),
            $sessionState,
            $window,
            $hhClient,
            new SentReplyRecorder($replies, $pacing, $outbox, $transactions, $operatorNotifier, $softDailyLimit, $hardDailyLimit),
            new ReplyRefusalRecorder($replies, $window, $sendingPause, $operatorNotifier, $retrySchedule),
            $clock,
        );
    }
}
