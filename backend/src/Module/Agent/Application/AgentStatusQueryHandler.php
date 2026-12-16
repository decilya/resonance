<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

use App\Shared\Domain\ClockInterface;
use App\Shared\Domain\OutboxBacklogInterface;
use App\Shared\Domain\SendingPauseInterface;

/**
 * Собирает состояние помощника из нескольких источников и вычисляет тревоги (TZ 5.6, 8.10.2).
 */
final class AgentStatusQueryHandler
{
    /** Процесс без сердцебиения дольше этого срока считается протухшим, секунд. */
    private const HEARTBEAT_STALE_AFTER_SECONDS = 90;

    /** Отставание группы больше этого числа сообщений — тревога. */
    private const CONSUMER_LAG_ALERT_THRESHOLD = 100;

    /** Отставание публикации больше этого числа строк — тревога. */
    private const OUTBOX_BACKLOG_ALERT_THRESHOLD = 50;

    /**
     * @param AgentStateInterface $state Состояние помощника
     * @param SendingPauseInterface $sendingPause Пауза отправки
     * @param KafkaLagReporterInterface $lagReporter Отставание групп и очереди необработанных
     * @param HeartbeatReaderInterface $heartbeatReader Сердцебиения процессов
     * @param SentTodayCounterInterface $sentToday Отправлено сегодня (из сводки)
     * @param OutboxBacklogInterface $outboxBacklog Отставание публикации исходящих событий
     * @param ClockInterface $clock Часы
     */
    public function __construct(
        private readonly AgentStateInterface $state,
        private readonly SendingPauseInterface $sendingPause,
        private readonly KafkaLagReporterInterface $lagReporter,
        private readonly HeartbeatReaderInterface $heartbeatReader,
        private readonly SentTodayCounterInterface $sentToday,
        private readonly OutboxBacklogInterface $outboxBacklog,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Собирает состояние помощника.
     *
     * @param AgentStatusQuery $query Владелец
     * @return AgentStatusResult Состояние и тревоги
     */
    public function getStatus(AgentStatusQuery $query): AgentStatusResult
    {
        $now = $this->clock->now()->getTimestamp();
        $consumerLags = $this->lagReporter->consumerLags();
        $deadLetters = $this->lagReporter->deadLetterSizes();
        $backlog = $this->outboxBacklog->countUnpublished();
        $parkedEvents = $this->outboxBacklog->countParked();

        $heartbeats = [];
        foreach ($this->heartbeatReader->readAll() as $heartbeat) {
            $heartbeats[] = new HeartbeatStatus(
                $heartbeat->processName,
                $heartbeat->lastBeatAt,
                $now - $heartbeat->lastBeatAt->getTimestamp() > self::HEARTBEAT_STALE_AFTER_SECONDS,
            );
        }

        $alerts = [];
        foreach ($consumerLags as $consumerLag) {
            if ($consumerLag->lag > self::CONSUMER_LAG_ALERT_THRESHOLD) {
                $alerts[] = sprintf('Отставание группы %s: %d сообщений', $consumerLag->group, $consumerLag->lag);
            }
        }
        foreach ($deadLetters as $deadLetter) {
            if ($deadLetter->count > 0) {
                $alerts[] = sprintf('В очереди необработанных %s: %d', $deadLetter->topic, $deadLetter->count);
            }
        }
        if ($backlog > self::OUTBOX_BACKLOG_ALERT_THRESHOLD) {
            $alerts[] = sprintf('Отставание публикации исходящих событий: %d строк', $backlog);
        }
        if ($parkedEvents > 0) {
            $alerts[] = sprintf('Припаркованных исходящих событий: %d (разбор: app:outbox:requeue-parked)', $parkedEvents);
        }
        foreach ($heartbeats as $heartbeat) {
            if ($heartbeat->stale) {
                $alerts[] = sprintf('Процесс %s не подаёт сердцебиение дольше %d секунд', $heartbeat->processName, self::HEARTBEAT_STALE_AFTER_SECONDS);
            }
        }

        return new AgentStatusResult(
            $this->state->isRunning(),
            $this->state->lastCycleAt(),
            $this->sentToday->countSentToday($query->userId),
            $consumerLags,
            $deadLetters,
            $heartbeats,
            $backlog,
            $parkedEvents,
            $this->sendingPause->isPaused(),
            $this->sendingPause->reason(),
            $alerts,
        );
    }
}
