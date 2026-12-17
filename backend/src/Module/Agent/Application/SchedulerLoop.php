<?php

declare(strict_types=1);

namespace App\Module\Agent\Application;

use App\Shared\Application\Messaging\StopSignalInterface;
use App\Shared\Domain\ClockInterface;
use App\Shared\Domain\HeartbeatReporterInterface;

/**
 * Долгоживущий цикл планировщика: раз в проход подаёт сердцебиение «scheduler» (не чаще раза в 30 секунд)
 * и запускает наступившие задачи; выходит по сигналу остановки между проходами (TZ 5.3, п. 6).
 */
final class SchedulerLoop
{
    /** Имя процесса в сердцебиении. */
    private const HEARTBEAT_NAME = 'scheduler';

    /** Как часто подаётся сердцебиение, секунд (TZ 5.6). */
    private const HEARTBEAT_INTERVAL_SECONDS = 30;

    /**
     * @param Scheduler $scheduler Ядро планировщика
     * @param HeartbeatReporterInterface $heartbeat Сердцебиение процесса
     * @param ClockInterface $clock Часы
     * @param StopSignalInterface $stopSignal Сигнал остановки
     * @param int $pauseMicroseconds Пауза между проходами, микросекунд
     */
    public function __construct(
        private readonly Scheduler $scheduler,
        private readonly HeartbeatReporterInterface $heartbeat,
        private readonly ClockInterface $clock,
        private readonly StopSignalInterface $stopSignal,
        private readonly int $pauseMicroseconds = 1_000_000,
    ) {
    }

    /**
     * Крутит проходы до сигнала остановки.
     *
     * @return void
     */
    public function run(): void
    {
        $lastBeatAt = 0;

        while (!$this->stopSignal->shouldStop()) {
            $now = $this->clock->now()->getTimestamp();
            if ($now - $lastBeatAt >= self::HEARTBEAT_INTERVAL_SECONDS) {
                $this->heartbeat->beat(self::HEARTBEAT_NAME);
                $lastBeatAt = $now;
            }

            $this->scheduler->runDueTasks();
            usleep($this->pauseMicroseconds);
        }
    }
}
