<?php

declare(strict_types=1);

namespace App\Shared\Application\Messaging;

use App\Shared\Domain\ClockInterface;
use App\Shared\Domain\HeartbeatReporterInterface;
use App\Shared\Domain\OperatorNotifierInterface;
use App\Shared\Domain\RetrySchedule;
use App\Shared\Application\Correlation\CorrelationContext;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Цикл получателя Kafka (TZ 5.3–5.4).
 *
 * Сообщение подтверждается только после того, как действие выполнено, а неудачи записаны в топик повторов
 * или в очередь необработанных: при падении в любой точке сообщение прочитается заново, а повтор безопасен,
 * потому что действия идемпотентны на уровне базы. Исключение из обработчика считается временной неудачей.
 * Сообщения с заголовком «не раньше» откладываются без потери и возвращаются по наступлении срока.
 * По сигналу остановки получатель дорабатывает текущее сообщение и выходит; по пределам переработки выходит сам;
 * ошибку чтения из брокера не глотает и не роняет процесс: закрывает источник и выходит с причиной «ошибка брокера».
 */
final readonly class ConsumerLoop
{
    /** Как часто подаётся сердцебиение, секунд (TZ 5.6). */
    private const int HEARTBEAT_INTERVAL_SECONDS = 30;

    /** Сколько ждать сообщения за один заход, миллисекунд. */
    private const int POLL_TIMEOUT_MS = 1000;

    /**
     * @param string $processName Имя процесса для сердцебиения (имя группы получателей)
     * @param MessageSourceInterface $source Источник сообщений
     * @param MessageRouter $router Выбор обработчика по топику
     * @param FailureRouterInterface $failures Повторы и очередь необработанных
     * @param RetrySchedule $retrySchedule Расписание повторов
     * @param HeartbeatReporterInterface $heartbeat Сердцебиение процесса
     * @param ClockInterface $clock Часы
     * @param CorrelationContext $correlation Сквозной номер цепочки
     * @param OperatorNotifierInterface $operatorNotifier Уведомления владельцу о сообщениях в очереди необработанных
     * @param LoggerInterface $logger Журнал
     * @param StopSignalInterface $stopSignal Сигнал остановки
     * @param RecycleLimits $limits Пределы плановой переработки
     */
    public function __construct(
        private string $processName,
        private MessageSourceInterface $source,
        private MessageRouter $router,
        private FailureRouterInterface $failures,
        private RetrySchedule $retrySchedule,
        private HeartbeatReporterInterface $heartbeat,
        private ClockInterface $clock,
        private CorrelationContext $correlation,
        private OperatorNotifierInterface $operatorNotifier,
        private LoggerInterface $logger,
        private StopSignalInterface $stopSignal,
        private RecycleLimits $limits,
    ) {
    }

    /**
     * Крутит цикл до сигнала остановки или предела переработки.
     *
     * @return ConsumerRunReport Причина выхода и число обработанных сообщений
     */
    public function run(): ConsumerRunReport
    {
        $startedAt = $this->clock->now()->getTimestamp();
        $lastBeatAt = 0;
        $processedCount = 0;

        while (true) {
            $now = $this->clock->now()->getTimestamp();
            if ($now - $lastBeatAt >= self::HEARTBEAT_INTERVAL_SECONDS) {
                $this->heartbeat->beat($this->processName);
                $lastBeatAt = $now;
            }

            $exitReason = $this->exitReason($processedCount, $now - $startedAt);
            if ($exitReason !== null) {
                $this->source->close();

                return new ConsumerRunReport($exitReason, $processedCount);
            }

            try {
                $message = $this->source->poll(self::POLL_TIMEOUT_MS);
            } catch (RuntimeException $brokerFailure) {
                // Брокер недоступен: выходим штатно, контейнер поднимет получателя заново и группа перераспределит разделы.
                $this->logger->error('Ошибка чтения из брокера, получатель завершает работу', ['exception' => $brokerFailure]);
                $this->source->close();

                return new ConsumerRunReport(ConsumerRunReport::REASON_BROKER_ERROR, $processedCount);
            }
            if ($message === null) {
                continue;
            }

            $notBefore = $message->notBefore();
            if ($notBefore !== null && $notBefore > $now) {
                // Время повтора ещё не пришло: раздел приостанавливается, сообщение остаётся неподтверждённым.
                $this->source->deferUntil($message, $notBefore);
                continue;
            }

            $this->process($message);
            ++$processedCount;
        }
    }

    /**
     * Причина выхода из цикла, если она есть.
     *
     * @param int $processedCount Сколько сообщений обработано
     * @param int $elapsedSeconds Сколько секунд работает процесс
     * @return string|null Причина (константа ConsumerRunReport::REASON_*) либо null, если выходить рано
     */
    private function exitReason(int $processedCount, int $elapsedSeconds): ?string
    {
        return match (true) {
            $this->stopSignal->shouldStop() => ConsumerRunReport::REASON_STOP_SIGNAL,
            $processedCount >= $this->limits->maxMessages => ConsumerRunReport::REASON_MESSAGE_LIMIT,
            $elapsedSeconds >= $this->limits->maxSeconds => ConsumerRunReport::REASON_TIME_LIMIT,
            memory_get_usage(true) > $this->limits->maxMemoryBytes => ConsumerRunReport::REASON_MEMORY_LIMIT,
            default => null,
        };
    }

    /**
     * Обрабатывает одно сообщение целиком: обработчик, запись неудачи, подтверждение.
     *
     * @param InboundMessage $message Сообщение
     * @return void
     */
    private function process(InboundMessage $message): void
    {
        $correlationId = $message->correlationId();
        if ($correlationId !== null) {
            $this->correlation->adopt($correlationId);
        } else {
            $this->correlation->startNew();
        }

        $outcome = $this->handle($message);

        match ($outcome->kind) {
            ConsumeOutcomeKind::Done => null,
            ConsumeOutcomeKind::Postpone => $this->failures->publishRetry($message, $message->attempt(), $outcome->delaySeconds, $outcome->reason),
            ConsumeOutcomeKind::Retry => $this->retryOrDeadLetter($message, $outcome),
            ConsumeOutcomeKind::DeadLetter => $this->deadLetter($message, $outcome->reason),
        };

        // Подтверждаем после того, как неудача записана: иначе сообщение пропало бы при падении между шагами.
        $this->source->commit($message);
    }

    /**
     * Вызывает обработчик; непредвиденное исключение — временная неудача, неразбираемое сообщение — постоянная.
     *
     * @param InboundMessage $message Сообщение
     * @return ConsumeOutcome Итог обработки
     */
    private function handle(InboundMessage $message): ConsumeOutcome
    {
        try {
            return $this->router->handlerFor($message->sourceTopic())->handle($message);
        } catch (MalformedMessageException | UnknownTopicException $permanentFailure) {
            $this->logger->error('Сообщение отвергнуто как неразбираемое', ['topic' => $message->topic, 'exception' => $permanentFailure]);

            return ConsumeOutcome::deadLetter($permanentFailure->getMessage());
        } catch (Throwable $failure) {
            $this->logger->error('Обработчик сообщения упал', ['topic' => $message->topic, 'attempt' => $message->attempt(), 'exception' => $failure]);

            return ConsumeOutcome::retry($failure::class);
        }
    }

    /**
     * Повторяет сообщение по расписанию либо, если повторы исчерпаны, отправляет в очередь необработанных.
     *
     * @param InboundMessage $message Сообщение
     * @param ConsumeOutcome $outcome Итог «повторить»
     * @return void
     */
    private function retryOrDeadLetter(InboundMessage $message, ConsumeOutcome $outcome): void
    {
        $failedAttempts = $message->attempt();
        if (!$this->retrySchedule->hasRetryLeft($failedAttempts)) {
            $this->deadLetter($message, sprintf('Повторы исчерпаны после %d попыток: %s', $failedAttempts, $outcome->reason));

            return;
        }

        $delaySeconds = $outcome->delaySeconds > 0 ? $outcome->delaySeconds : $this->retrySchedule->delayAfterFailure($failedAttempts);
        $this->failures->publishRetry($message, $failedAttempts + 1, $delaySeconds, $outcome->reason);
    }

    /**
     * Отправляет сообщение в очередь необработанных и уведомляет владельца.
     *
     * @param InboundMessage $message Сообщение
     * @param string $reason Причина
     * @return void
     */
    private function deadLetter(InboundMessage $message, string $reason): void
    {
        $deadLetterTopic = $this->failures->publishDeadLetter($message, $reason);

        if ($deadLetterTopic === '') {
            // Очереди для этого топика нет: сообщение не теряется молча — журнал и уведомление.
            $this->logger->critical('Сообщение не обработано и отброшено: очереди необработанных для топика нет', ['topic' => $message->sourceTopic(), 'key' => $message->key, 'reason' => $reason]);
            $this->operatorNotifier->notify(sprintf('Сообщение %s (ключ %s) не обработано и отброшено: %s', $message->sourceTopic(), $message->key, $reason));

            return;
        }

        $this->logger->error('Сообщение отправлено в очередь необработанных', ['topic' => $message->sourceTopic(), 'deadLetterTopic' => $deadLetterTopic, 'key' => $message->key, 'reason' => $reason]);
        $this->operatorNotifier->notify(sprintf('Сообщение %s (ключ %s) в очереди необработанных %s: %s', $message->sourceTopic(), $message->key, $deadLetterTopic, $reason));
    }
}
