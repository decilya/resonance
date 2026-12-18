<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Reply\UI\Console;

use App\Module\Reply\Application\RetryReplyHandler;
use App\Module\Reply\Domain\ReplyStatus;
use App\Module\Reply\Domain\ReplyToSend;
use App\Module\Reply\UI\Console\RetryReplyConsoleCommand;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Support\FixedOwner;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Support\InMemoryReplyRepository;
use Tests\Support\RecordingOutboxRecorder;

/**
 * Тесты команды ручного повтора отклика app:reply:retry.
 */
final class RetryReplyConsoleCommandTest extends TestCase
{
    private const string REPLY_ID = '018f0000-0000-7000-8000-00000000cccc';

    private InMemoryReplyRepository $replies;

    private RecordingOutboxRecorder $outbox;

    private CommandTester $tester;

    /**
     * Собирает команду над хранилищем в памяти.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->replies = new InMemoryReplyRepository();
        $this->outbox = new RecordingOutboxRecorder();
        $this->tester = new CommandTester(new RetryReplyConsoleCommand(
            new RetryReplyHandler($this->replies, $this->outbox, new ImmediateTransactionRunner()),
            new FixedOwner(),
        ));
    }

    /**
     * Отклик в состоянии «ошибка» возвращается в очередь, пишется событие letter.generated.
     *
     * @return void
     */
    public function testErroredReplyIsRequeued(): void
    {
        $this->replies->add($this->reply(ReplyStatus::Error));

        $exitCode = $this->tester->execute(['replyId' => self::REPLY_ID]);

        self::assertSame(Command::SUCCESS, $exitCode);
        self::assertSame(ReplyStatus::Queued, $this->replies->getToSend(self::REPLY_ID)->status);
        self::assertSame('letter.generated', $this->outbox->events[0]->topic);
        self::assertStringContainsString('возвращён в очередь', $this->tester->getDisplay());
    }

    /**
     * Отправленный отклик повторять нельзя: код ошибки, событий нет.
     *
     * @return void
     */
    public function testSentReplyIsNotRetryable(): void
    {
        $this->replies->add($this->reply(ReplyStatus::Sent));

        $exitCode = $this->tester->execute(['replyId' => self::REPLY_ID]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertSame([], $this->outbox->events);
    }

    /**
     * Неизвестный отклик — понятное сообщение и код ошибки.
     *
     * @return void
     */
    public function testUnknownReplyFails(): void
    {
        $exitCode = $this->tester->execute(['replyId' => self::REPLY_ID]);

        self::assertSame(Command::FAILURE, $exitCode);
        self::assertStringContainsString('не найден', $this->tester->getDisplay());
    }

    /**
     * Собирает отклик владельца-заглушки.
     *
     * @param ReplyStatus $status Состояние
     * @return ReplyToSend Отклик
     */
    private function reply(ReplyStatus $status): ReplyToSend
    {
        return new ReplyToSend(self::REPLY_ID, FixedOwner::ID, $status, new DateTimeImmutable('2026-12-17 10:00:00'), 'Письмо', 'https://hh.ru/vacancy/1', null);
    }
}
