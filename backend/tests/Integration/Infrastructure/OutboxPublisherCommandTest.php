<?php

declare(strict_types=1);

namespace Tests\Integration\Infrastructure;

use App\Shared\Domain\OutboxEvent;
use App\Shared\Application\Correlation\CorrelationContext;
use App\Shared\Infrastructure\Logging\CorrelationLogger;
use App\Shared\Infrastructure\Outbox\LeaseClaimRepository;
use App\Shared\Infrastructure\Outbox\OutboxBatchPublisher;
use App\Shared\Infrastructure\Outbox\OutboxPublisherCommand;
use App\Shared\Infrastructure\Outbox\OutboxRecorder;
use App\Shared\Infrastructure\SystemClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Uid\Uuid;
use Tests\Integration\IntegrationTestCase;
use Tests\Support\FakeEventProducer;
use Tests\Support\RecordingHeartbeatReporter;
use Tests\Support\RecordingOperatorNotifier;

/**
 * Тест консольной команды отправителя: один проход с опцией --once.
 */
final class OutboxPublisherCommandTest extends IntegrationTestCase
{
    /**
     * Команда с --once отправляет накопленное событие, стучит сердцебиением и завершается.
     *
     * @return void
     */
    public function testOnceModePublishesPendingEventAndBeats(): void
    {
        $this->connection->executeStatement('DELETE FROM outbox_events');
        $correlation = new CorrelationContext();
        (new OutboxRecorder($this->connection, $correlation))->record(new OutboxEvent(
            'vacancy',
            Uuid::v7()->toRfc4122(),
            'vacancy.parsed',
            'vacancy.parsed',
            '555',
            ['hhVacancyId' => '555'],
        ));
        $producer = new FakeEventProducer();
        $heartbeat = new RecordingHeartbeatReporter();
        $clock = new SystemClock();
        $command = new OutboxPublisherCommand(
            new OutboxBatchPublisher(new LeaseClaimRepository($this->connection), $producer, new RecordingOperatorNotifier(), 'test'),
            $heartbeat,
            $clock,
            new CorrelationLogger($correlation, $clock, '/dev/null'),
        );

        $tester = new CommandTester($command);
        $exitCode = $tester->execute(['--once' => true]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertCount(1, $producer->sentMessages);
        self::assertSame('555', $producer->sentMessages[0]['key']);
        self::assertSame(['outbox-publisher'], $heartbeat->beats);
    }
}
