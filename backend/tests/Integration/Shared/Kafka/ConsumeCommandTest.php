<?php

declare(strict_types=1);

namespace Tests\Integration\Shared\Kafka;

use App\Shared\Infrastructure\Kafka\ConsumeCommand;
use App\Shared\Infrastructure\Kafka\ConsumerLoopFactory;
use App\Shared\Infrastructure\Kafka\RequestedStopSignal;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Проверка сборки получателей контейнером: команда app:consume подключена, знает группы из настройки
 * и отвергает неизвестную группу, не подключаясь к Kafka.
 */
final class ConsumeCommandTest extends KernelTestCase
{
    /**
     * Неизвестная группа — код «неверный ввод» и список доступных групп.
     *
     * @return void
     */
    public function testUnknownGroupIsRejectedWithAvailableGroups(): void
    {
        $tester = new CommandTester((new Application(self::bootKernel()))->find('app:consume'));

        $exitCode = $tester->execute(['group' => 'no-such-group']);

        self::assertSame(Command::INVALID, $exitCode);
        self::assertStringContainsString('vacancy-parser', $tester->getDisplay());
        self::assertStringContainsString('retry-handler', $tester->getDisplay());
    }

    /**
     * SIGTERM и SIGINT не завершают процесс сразу: команда поднимает флаг остановки, цикл доработает сообщение и выйдет сам.
     *
     * @return void
     */
    public function testTermSignalRaisesStopFlagInsteadOfExiting(): void
    {
        self::bootKernel();
        $stopSignal = new RequestedStopSignal();
        $factory = self::getContainer()->get(ConsumerLoopFactory::class);
        self::assertInstanceOf(ConsumerLoopFactory::class, $factory);
        $command = new ConsumeCommand($factory, new NullLogger(), $stopSignal);

        self::assertSame([SIGTERM, SIGINT], $command->getSubscribedSignals());
        self::assertFalse($stopSignal->shouldStop());
        self::assertFalse($command->handleSignal(SIGTERM));
        self::assertTrue($stopSignal->shouldStop());
    }

    /**
     * Ручное переигрывание отвергает неизвестную очередь, не подключаясь к Kafka.
     *
     * @return void
     */
    public function testDeadLetterReplayRejectsUnknownQueue(): void
    {
        $tester = new CommandTester((new Application(self::bootKernel()))->find('app:dlq:replay'));

        $exitCode = $tester->execute(['topic' => 'no.such.queue']);

        self::assertSame(Command::INVALID, $exitCode);
        self::assertStringContainsString('dlq.reply.send', $tester->getDisplay());
    }
}
