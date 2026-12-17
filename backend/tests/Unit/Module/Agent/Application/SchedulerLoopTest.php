<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Agent\Application;

use App\Module\Agent\Application\Scheduler;
use App\Module\Agent\Application\SchedulerLoop;
use App\Shared\Application\Messaging\StopSignalInterface;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tests\Support\FixedClock;
use Tests\Support\InMemoryAgentState;
use Tests\Support\RecordingHeartbeatReporter;
use Tests\Support\RecordingLogger;
use Tests\Support\RecordingScheduledTask;

/**
 * Тесты цикла планировщика: сердцебиение «scheduler», выполнение задач и выход по сигналу остановки.
 */
final class SchedulerLoopTest extends TestCase
{
    /**
     * Цикл подаёт сердцебиение, выполняет наступившие задачи и выходит, когда просят остановиться.
     *
     * @return void
     */
    public function testLoopBeatsRunsTasksAndStopsOnSignal(): void
    {
        $clock = new FixedClock(new DateTimeImmutable('2026-12-16 10:00:00'));
        $purge = new RecordingScheduledTask('purge', false);
        $heartbeat = new RecordingHeartbeatReporter();
        $stopAfterTwoChecks = new class implements StopSignalInterface {
            private int $checks = 0;

            /**
             * Просит остановиться со второй проверки: цикл успевает сделать один проход.
             *
             * @return bool true со второй проверки
             */
            #[\Override]
            public function shouldStop(): bool
            {
                return ++$this->checks > 1;
            }
        };
        $loop = new SchedulerLoop(
            new Scheduler([$purge], new InMemoryAgentState(), $clock, new RecordingLogger()),
            $heartbeat,
            $clock,
            $stopAfterTwoChecks,
            0,
        );

        $loop->run();

        self::assertSame(1, $purge->runCount);
        self::assertSame(['scheduler'], $heartbeat->beats);
    }
}
