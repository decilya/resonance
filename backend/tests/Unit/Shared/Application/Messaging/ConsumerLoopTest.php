<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\Application\Messaging;

use App\Shared\Application\Correlation\CorrelationContext;
use App\Shared\Application\Messaging\ConsumeOutcome;
use App\Shared\Application\Messaging\ConsumerLoop;
use App\Shared\Application\Messaging\ConsumerRunReport;
use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Application\Messaging\MalformedMessageException;
use App\Shared\Application\Messaging\MessageRouter;
use App\Shared\Application\Messaging\MessageSourceInterface;
use App\Shared\Application\Messaging\RecycleLimits;
use App\Shared\Domain\RetrySchedule;
use App\Shared\Infrastructure\Kafka\KafkaFailureRouter;
use App\Shared\Infrastructure\Logging\TextScrubber;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Uid\Uuid;
use Tests\Support\ClosureMessageHandler;
use Tests\Support\FailingPollMessageSource;
use Tests\Support\FakeEventProducer;
use Tests\Support\FixedClock;
use Tests\Support\FixedRandom;
use Tests\Support\InMemoryMessageSource;
use Tests\Support\RecordingHeartbeatReporter;
use Tests\Support\RecordingOperatorNotifier;
use Tests\Support\StopWhenQueueEmpty;

/**
 * Тесты цикла получателя Kafka (TZ 5.3–5.4): подтверждение только после действия, повторы с паузами,
 * очередь необработанных, отсрочка, сердцебиение и плановая переработка.
 */
final class ConsumerLoopTest extends TestCase
{
    private const string SOURCE_TOPIC = 'letter.generated';

    private const string RETRY_TOPIC = 'reply.send.retry';

    private FixedClock $clock;

    private InMemoryMessageSource $source;

    private FakeEventProducer $producer;

    private RecordingOperatorNotifier $notifier;

    private RecordingHeartbeatReporter $heartbeat;

    private CorrelationContext $correlation;

    /** @var list<string> Сквозные номера, увиденные обработчиком */
    private array $seenCorrelationIds = [];

    /**
     * Готовит часы, источник и записывающие границы.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->clock = new FixedClock(new DateTimeImmutable('2026-12-16T10:00:00+00:00'));
        $this->source = new InMemoryMessageSource($this->clock);
        $this->producer = new FakeEventProducer();
        $this->notifier = new RecordingOperatorNotifier();
        $this->heartbeat = new RecordingHeartbeatReporter();
        $this->correlation = new CorrelationContext();
    }

    /**
     * Успешная обработка: сообщение подтверждено, неудач не записано, сердцебиение подано.
     *
     * @return void
     */
    public function testSuccessfulMessageIsCommittedAfterHandling(): void
    {
        $handler = new ClosureMessageHandler(self::SOURCE_TOPIC, static fn (): ConsumeOutcome => ConsumeOutcome::done());
        $message = $this->message('r-1');
        $this->source->push($message);

        $report = $this->loop($handler)->run();

        self::assertSame(ConsumerRunReport::REASON_STOP_SIGNAL, $report->exitReason);
        self::assertSame(1, $report->processedCount);
        self::assertSame([$message], $this->source->committed);
        self::assertSame([], $this->producer->sentMessages);
        self::assertSame(['group-a'], $this->heartbeat->beats);
        self::assertTrue($this->source->closed);
    }

    /**
     * Временная неудача: сообщение уходит в топик повторов с заголовками попытки, времени, источника и ошибки,
     * и только потом подтверждается; пауза первого повтора — 30 секунд.
     *
     * @return void
     */
    public function testRetryGoesToRetryTopicWithHeadersThenCommits(): void
    {
        $handler = new ClosureMessageHandler(self::SOURCE_TOPIC, static fn (): ConsumeOutcome => ConsumeOutcome::retry('таймаут hh.ru'));
        $this->source->push($this->message('r-1'));

        $this->loop($handler)->run();

        self::assertCount(1, $this->producer->sentMessages);
        $sent = $this->producer->sentMessages[0];
        self::assertSame(self::RETRY_TOPIC, $sent['topic']);
        self::assertSame('r-1', $sent['key']);
        self::assertSame('{"replyId":"r-1"}', $sent['body']);
        self::assertSame('2', $sent['headers']['attempt']);
        self::assertSame((string) ($this->clock->now()->getTimestamp() + 30), $sent['headers']['not-before']);
        self::assertSame(self::SOURCE_TOPIC, $sent['headers']['source-topic']);
        self::assertSame('таймаут hh.ru', $sent['headers']['error-text']);
        self::assertCount(1, $this->source->committed);
    }

    /**
     * Исключение из обработчика — временная неудача: не теряется и не роняет получателя.
     *
     * @return void
     */
    public function testExceptionIsTreatedAsTemporaryFailure(): void
    {
        $handler = new ClosureMessageHandler(self::SOURCE_TOPIC, static function (): ConsumeOutcome {
            throw new RuntimeException('сбой');
        });
        $this->source->push($this->message('r-1'));

        $this->loop($handler)->run();

        self::assertSame(self::RETRY_TOPIC, $this->producer->sentMessages[0]['topic']);
        self::assertSame(RuntimeException::class, $this->producer->sentMessages[0]['headers']['error-code']);
        self::assertCount(1, $this->source->committed);
    }

    /**
     * Ошибка чтения из брокера не роняет процесс исключением: источник закрывается, выход с причиной «ошибка брокера».
     *
     * @return void
     */
    public function testBrokerReadFailureClosesSourceAndExitsWithReason(): void
    {
        $brokenSource = new FailingPollMessageSource();
        // Сигнал остановки в тестах следит за очередью $this->source: пока она не пуста, остановки по сигналу нет.
        $this->source->push($this->message('unread'));
        $handler = new ClosureMessageHandler(self::SOURCE_TOPIC, static fn (): ConsumeOutcome => ConsumeOutcome::done());

        $report = $this->loop($handler, source: $brokenSource)->run();

        self::assertSame(ConsumerRunReport::REASON_BROKER_ERROR, $report->exitReason);
        self::assertSame(0, $report->processedCount);
        self::assertTrue($brokenSource->closed);
    }

    /**
     * Вторая пауза — 5 минут; после третьей неудачи подряд — очередь необработанных с историей попыток и уведомлением.
     *
     * @return void
     */
    public function testRetriesFollowScheduleThenDeadLetterWithHistory(): void
    {
        $handler = new ClosureMessageHandler(self::SOURCE_TOPIC, static fn (): ConsumeOutcome => ConsumeOutcome::retry('сеть'));

        $this->source->push($this->message('r-1', attempt: 2));
        $this->loop($handler)->run();
        self::assertSame((string) ($this->clock->now()->getTimestamp() + 300), $this->producer->sentMessages[0]['headers']['not-before']);

        $this->source->push($this->message('r-1', attempt: 3, history: '[{"attempt":1},{"attempt":2}]'));
        $this->loop($handler)->run();

        $deadLetter = $this->producer->sentMessages[1];
        self::assertSame('dlq.reply.send', $deadLetter['topic']);
        $history = json_decode($deadLetter['headers']['attempt-history'], true, 8, JSON_THROW_ON_ERROR);
        self::assertIsArray($history);
        self::assertCount(3, $history);
        self::assertStringContainsString('Повторы исчерпаны после 3 попыток', $deadLetter['headers']['error-text']);
        self::assertCount(1, $this->notifier->notifications);
        self::assertStringContainsString('dlq.reply.send', $this->notifier->notifications[0]);
    }

    /**
     * Постоянная неудача и неразбираемое сообщение сразу идут в очередь необработанных, без повторов.
     *
     * @return void
     */
    public function testPermanentFailureAndMalformedMessageGoStraightToDeadLetter(): void
    {
        $permanent = new ClosureMessageHandler(self::SOURCE_TOPIC, static fn (): ConsumeOutcome => ConsumeOutcome::deadLetter('нет резюме'));
        $this->source->push($this->message('r-1'));
        $this->loop($permanent)->run();

        $malformed = new ClosureMessageHandler(self::SOURCE_TOPIC, static function (InboundMessage $message): ConsumeOutcome {
            throw new MalformedMessageException('нет поля');
        });
        $this->source->push($this->message('r-2'));
        $this->loop($malformed)->run();

        self::assertSame(['dlq.reply.send', 'dlq.reply.send'], array_column($this->producer->sentMessages, 'topic'));
        self::assertCount(2, $this->source->committed);
    }

    /**
     * Для топика без очереди необработанных сообщение не пропадает молча: уведомление владельцу, затем подтверждение.
     *
     * @return void
     */
    public function testDeadLetterWithoutDlqTopicNotifiesOwner(): void
    {
        $handler = new ClosureMessageHandler('vacancy.parsed', static fn (): ConsumeOutcome => ConsumeOutcome::deadLetter('модель ответила мусором'));
        $this->source->push(new InboundMessage('vacancy.parsed', 0, 5, 'v-1', '{}'));

        $this->loop($handler)->run();

        self::assertSame([], $this->producer->sentMessages);
        self::assertCount(1, $this->notifier->notifications);
        self::assertStringContainsString('отброшено', $this->notifier->notifications[0]);
        self::assertCount(1, $this->source->committed);
    }

    /**
     * Отсрочка (ночь, предел) — не неудача: номер попытки сохраняется, пауза берётся из итога.
     *
     * @return void
     */
    public function testPostponeKeepsAttemptNumber(): void
    {
        $handler = new ClosureMessageHandler(self::SOURCE_TOPIC, static fn (): ConsumeOutcome => ConsumeOutcome::postpone('ночная пауза', 3600));
        $this->source->push($this->message('r-1', attempt: 2));

        $this->loop($handler)->run();

        $sent = $this->producer->sentMessages[0];
        self::assertSame('2', $sent['headers']['attempt']);
        self::assertSame((string) ($this->clock->now()->getTimestamp() + 3600), $sent['headers']['not-before']);
    }

    /**
     * Сообщение из топика повторов обрабатывается обработчиком исходного топика; ранее срока оно откладывается,
     * не подтверждается и возвращается, когда срок пришёл.
     *
     * @return void
     */
    public function testRetryMessageIsDeferredUntilDueThenHandledBySourceTopicHandler(): void
    {
        $handler = new ClosureMessageHandler(self::SOURCE_TOPIC, static fn (): ConsumeOutcome => ConsumeOutcome::done());
        $notBefore = $this->clock->now()->getTimestamp() + 30;
        $retryMessage = new InboundMessage(self::RETRY_TOPIC, 0, 7, 'r-1', '{"replyId":"r-1"}', [
            'attempt' => '2',
            'not-before' => (string) $notBefore,
            'source-topic' => self::SOURCE_TOPIC,
        ]);
        $this->source->push($retryMessage);

        $this->loop($handler)->run();
        self::assertSame(1, $this->source->deferredCount());
        self::assertSame([], $handler->handled);
        self::assertSame([], $this->source->committed);

        $this->clock->travelTo($this->clock->now()->modify('+31 seconds'));
        $this->source->push($this->message('r-2'));
        $this->loop($handler)->run();

        self::assertCount(2, $handler->handled);
        self::assertSame($retryMessage, current($handler->handled));
        self::assertCount(2, $this->source->committed);
    }

    /**
     * Сквозной номер цепочки берётся из заголовка; без заголовка начинается новая цепочка.
     *
     * @return void
     */
    public function testCorrelationIdIsAdoptedFromHeader(): void
    {
        $handler = new ClosureMessageHandler(self::SOURCE_TOPIC, function (): ConsumeOutcome {
            $this->seenCorrelationIds[] = $this->correlation->current();

            return ConsumeOutcome::done();
        });
        $chainId = Uuid::v7()->toRfc4122();
        $this->source->push($this->message('r-1', correlationId: $chainId));
        $this->source->push($this->message('r-2'));

        $this->loop($handler)->run();

        self::assertCount(2, $this->seenCorrelationIds);
        self::assertSame($chainId, $this->seenCorrelationIds[0]);
        self::assertNotSame($chainId, $this->seenCorrelationIds[1]);
    }

    /**
     * Плановая переработка: после заданного числа сообщений получатель выходит сам и закрывает источник.
     *
     * @return void
     */
    public function testMessageLimitRecyclesProcess(): void
    {
        $handler = new ClosureMessageHandler(self::SOURCE_TOPIC, static fn (): ConsumeOutcome => ConsumeOutcome::done());
        foreach (['a', 'b', 'c'] as $key) {
            $this->source->push($this->message($key));
        }

        $report = $this->loop($handler, new RecycleLimits(2, 3600, PHP_INT_MAX))->run();

        self::assertSame(ConsumerRunReport::REASON_MESSAGE_LIMIT, $report->exitReason);
        self::assertSame(2, $report->processedCount);
        self::assertCount(2, $this->source->committed);
        self::assertTrue($this->source->closed);
    }

    /**
     * Переработка по памяти и по времени.
     *
     * @return void
     */
    public function testMemoryAndTimeLimitsRecycleProcess(): void
    {
        $handler = new ClosureMessageHandler(self::SOURCE_TOPIC, static fn (): ConsumeOutcome => ConsumeOutcome::done());
        $this->source->push($this->message('a'));

        $byMemory = $this->loop($handler, new RecycleLimits(500, 3600, 1))->run();
        $byTime = $this->loop($handler, new RecycleLimits(500, 0, PHP_INT_MAX))->run();

        self::assertSame(ConsumerRunReport::REASON_MEMORY_LIMIT, $byMemory->exitReason);
        self::assertSame(ConsumerRunReport::REASON_TIME_LIMIT, $byTime->exitReason);
        self::assertSame([], $this->source->committed);
    }

    /**
     * Собирает цикл с заданным обработчиком и (по умолчанию) переработкой по 500 сообщений, часу и 128 МБ.
     *
     * @param ClosureMessageHandler $handler Обработчик топика
     * @param RecycleLimits|null $limits Пределы переработки
     * @return ConsumerLoop Цикл для проверки
     */
    private function loop(ClosureMessageHandler $handler, ?RecycleLimits $limits = null, ?MessageSourceInterface $source = null): ConsumerLoop
    {
        $random = new FixedRandom(0);

        return new ConsumerLoop(
            'group-a',
            $source ?? $this->source,
            new MessageRouter([$handler]),
            new KafkaFailureRouter($this->producer, $this->clock, new TextScrubber(), self::RETRY_TOPIC, [self::SOURCE_TOPIC => 'dlq.reply.send']),
            new RetrySchedule($random),
            $this->heartbeat,
            $this->clock,
            $this->correlation,
            $this->notifier,
            new NullLogger(),
            new StopWhenQueueEmpty($this->source),
            $limits ?? new RecycleLimits(500, 3600, 128 * 1024 * 1024),
        );
    }

    /**
     * Сообщение топика letter.generated.
     *
     * @param string $key Ключ (номер отклика)
     * @param int $attempt Номер попытки
     * @param string $history История попыток в заголовке; пусто — заголовка нет
     * @param string $correlationId Сквозной номер; пусто — заголовка нет
     * @return InboundMessage Сообщение
     */
    private function message(string $key, int $attempt = 1, string $history = '', string $correlationId = ''): InboundMessage
    {
        $headers = $attempt > 1 ? ['attempt' => (string) $attempt] : [];
        if ($history !== '') {
            $headers['attempt-history'] = $history;
        }
        if ($correlationId !== '') {
            $headers['correlation-id'] = $correlationId;
        }

        return new InboundMessage(self::SOURCE_TOPIC, 0, random_int(1, 1000000), $key, '{"replyId":"' . $key . '"}', $headers);
    }
}
