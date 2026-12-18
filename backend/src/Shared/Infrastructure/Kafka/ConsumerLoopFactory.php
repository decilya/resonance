<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Kafka;

use App\Shared\Application\Correlation\CorrelationContext;
use App\Shared\Application\Messaging\ConsumerLoop;
use App\Shared\Application\Messaging\FailureRouterInterface;
use App\Shared\Application\Messaging\MessageRouter;
use App\Shared\Application\Messaging\RecycleLimits;
use App\Shared\Application\Messaging\StopSignalInterface;
use App\Shared\Domain\ClockInterface;
use App\Shared\Domain\HeartbeatReporterInterface;
use App\Shared\Domain\OperatorNotifierInterface;
use App\Shared\Domain\RetrySchedule;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;

/**
 * Собирает цикл получателя для именованной группы: топики группы берутся из настройки, остальное — общее.
 * Пределы плановой переработки — 500 сообщений, 3600 секунд или 128 МБ (TZ 5.3, п. 7).
 */
final readonly class ConsumerLoopFactory
{
    /** Сколько сообщений обработать до плановой переработки. */
    private const int MAX_MESSAGES = 500;

    /** Сколько секунд проработать до плановой переработки. */
    private const int MAX_SECONDS = 3600;

    /** Сколько байт занятой памяти допустимо до плановой переработки (128 МБ). */
    private const int MAX_MEMORY_BYTES = 128 * 1024 * 1024;

    /**
     * @param MessageSourceFactory $sources Фабрика источников сообщений
     * @param array<string, list<string>> $topicsByGroup Топики каждой группы получателей
     * @param MessageRouter $router Выбор обработчика по топику
     * @param FailureRouterInterface $failures Повторы и очередь необработанных
     * @param RetrySchedule $retrySchedule Расписание повторов
     * @param HeartbeatReporterInterface $heartbeat Сердцебиение процесса
     * @param ClockInterface $clock Часы
     * @param CorrelationContext $correlation Сквозной номер цепочки
     * @param OperatorNotifierInterface $operatorNotifier Уведомления владельцу
     * @param LoggerInterface $logger Журнал
     * @param StopSignalInterface $stopSignal Сигнал остановки
     */
    public function __construct(
        private MessageSourceFactory $sources,
        private array $topicsByGroup,
        private MessageRouter $router,
        private FailureRouterInterface $failures,
        private RetrySchedule $retrySchedule,
        private HeartbeatReporterInterface $heartbeat,
        private ClockInterface $clock,
        private CorrelationContext $correlation,
        private OperatorNotifierInterface $operatorNotifier,
        private LoggerInterface $logger,
        private StopSignalInterface $stopSignal,
    ) {
    }

    /**
     * Создаёт цикл получателя группы.
     *
     * @param string $group Имя группы получателей
     * @return ConsumerLoop Готовый цикл
     * @throws InvalidArgumentException Если группа не описана в настройке
     */
    public function createForGroup(string $group): ConsumerLoop
    {
        $topics = $this->topicsByGroup[$group] ?? throw new InvalidArgumentException(sprintf('Неизвестная группа получателей %s', $group));

        return new ConsumerLoop(
            $group,
            $this->sources->create($group, $topics),
            $this->router,
            $this->failures,
            $this->retrySchedule,
            $this->heartbeat,
            $this->clock,
            $this->correlation,
            $this->operatorNotifier,
            $this->logger,
            $this->stopSignal,
            new RecycleLimits(self::MAX_MESSAGES, self::MAX_SECONDS, self::MAX_MEMORY_BYTES),
        );
    }

    /**
     * Имена известных групп.
     *
     * @return list<string> Группы получателей
     */
    public function groups(): array
    {
        return array_keys($this->topicsByGroup);
    }
}
