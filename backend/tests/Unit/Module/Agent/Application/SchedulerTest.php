<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Agent\Application;

use App\Module\Agent\Application\Scheduler;
use App\Module\Agent\Domain\DailySchedule;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Tests\Support\FixedClock;
use Tests\Support\InMemoryAgentState;
use Tests\Support\RecordingLogger;
use Tests\Support\RecordingScheduledTask;

/**
 * Тесты ядра планировщика: сроки, включённость помощника, отметка цикла и устойчивость к падению задачи.
 */
final class SchedulerTest extends TestCase
{
    private FixedClock $clock;

    private InMemoryAgentState $agentState;

    private RecordingLogger $logger;

    /**
     * Готовит часы, состояние помощника и журнал.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->clock = new FixedClock(new DateTimeImmutable('2026-12-16 10:00:00'));
        $this->agentState = new InMemoryAgentState();
        $this->logger = new RecordingLogger();
    }

    /**
     * Пока помощник выключен, задачи поиска и опроса не идут, а служебная (очистка) идёт.
     *
     * @return void
     */
    public function testAgentTasksWaitWhileAgentIsStopped(): void
    {
        $search = new RecordingScheduledTask('search', true);
        $purge = new RecordingScheduledTask('purge', false);

        (new Scheduler([$search, $purge], $this->agentState, $this->clock, $this->logger))->runDueTasks();

        self::assertSame(0, $search->runCount);
        self::assertSame(1, $purge->runCount);
        self::assertNull($this->agentState->lastCycle);
    }

    /**
     * При включённом помощнике задача идёт, а цикл отмечается.
     *
     * @return void
     */
    public function testRunningAgentTaskRunsAndRecordsCycle(): void
    {
        $this->agentState->start();
        $search = new RecordingScheduledTask('search', true);

        (new Scheduler([$search], $this->agentState, $this->clock, $this->logger))->runDueTasks();

        self::assertSame(1, $search->runCount);
        self::assertNotNull($this->agentState->lastCycle);
    }

    /**
     * Задача, ждавшая включения, идёт сразу после него: срок «потерян» не был.
     *
     * @return void
     */
    public function testTaskRunsRightAfterAgentIsStarted(): void
    {
        $search = new RecordingScheduledTask('search', true);
        $scheduler = new Scheduler([$search], $this->agentState, $this->clock, $this->logger);

        $scheduler->runDueTasks();
        $this->agentState->start();
        $scheduler->runDueTasks();

        self::assertSame(1, $search->runCount);
    }

    /**
     * Повторный проход до истечения интервала задачу не запускает, после — запускает.
     *
     * @return void
     */
    public function testTaskRunsOncePerInterval(): void
    {
        $this->agentState->start();
        $search = new RecordingScheduledTask('search', true);
        $scheduler = new Scheduler([$search], $this->agentState, $this->clock, $this->logger);

        $scheduler->runDueTasks();
        $this->clock->travelTo(new DateTimeImmutable('2026-12-16 10:04:59'));
        $scheduler->runDueTasks();
        $this->clock->travelTo(new DateTimeImmutable('2026-12-16 10:05:00'));
        $scheduler->runDueTasks();

        self::assertSame(2, $search->runCount);
    }

    /**
     * Упавшая задача журналируется, не мешает остальным и не отмечает цикл; следующий запуск — по расписанию.
     *
     * @return void
     */
    public function testFailingTaskDoesNotStopOthersOrRecordCycle(): void
    {
        $this->agentState->start();
        $broken = new RecordingScheduledTask('search', true, fails: true);
        $purge = new RecordingScheduledTask('purge', false);
        $scheduler = new Scheduler([$broken, $purge], $this->agentState, $this->clock, $this->logger);

        $scheduler->runDueTasks();
        $scheduler->runDueTasks();

        self::assertSame(1, $broken->runCount);
        self::assertSame(1, $purge->runCount);
        self::assertNull($this->agentState->lastCycle);
        self::assertSame('error', $this->logger->records[0][0]);
    }

    /**
     * Перезапуск после часа очистки: суточная задача догоняет пропущенный срок один раз,
     * а второй проход в те же сутки её не запускает. Пока процесс не перезапущен, вне срока она не идёт.
     *
     * @return void
     */
    public function testDailyTaskCatchesUpOnceAfterRestartAndNotAgainSameDay(): void
    {
        $this->clock->travelTo(new DateTimeImmutable('2026-12-16 10:00:00', new DateTimeZone('Europe/Moscow')));
        $dailySchedule = new DailySchedule(4, 0, new DateTimeZone('Europe/Moscow'));
        $purge = new RecordingScheduledTask('purge', false, schedule: $dailySchedule);
        $restartedScheduler = new Scheduler([$purge], $this->agentState, $this->clock, $this->logger);

        $restartedScheduler->runDueTasks();
        $restartedScheduler->runDueTasks();
        $this->clock->travelTo(new DateTimeImmutable('2026-12-17 03:59:00', new DateTimeZone('Europe/Moscow')));
        $restartedScheduler->runDueTasks();
        $runsBeforeNextSlot = $purge->runCount;

        $this->clock->travelTo(new DateTimeImmutable('2026-12-17 04:00:00', new DateTimeZone('Europe/Moscow')));
        $restartedScheduler->runDueTasks();

        self::assertSame([1, 2], [$runsBeforeNextSlot, $purge->runCount]);
    }
}
