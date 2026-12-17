<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\Application\Messaging;

use App\Shared\Application\Messaging\DeadLetterReplayer;
use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Domain\EventPublishFailedException;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeEventProducer;
use Tests\Support\FixedClock;
use Tests\Support\InMemoryMessageSource;

/**
 * Тесты переигрывания очереди необработанных: сообщение возвращается в исходный топик с первой попыткой
 * и подтверждается только после успешной отправки.
 */
final class DeadLetterReplayerTest extends TestCase
{
    private InMemoryMessageSource $source;

    /**
     * Готовит источник в памяти.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->source = new InMemoryMessageSource(new FixedClock(new DateTimeImmutable('2026-12-17 10:00:00')));
    }

    /**
     * Сообщение уходит в исходный топик с тем же ключом и телом; попытка сброшена, служебные заголовки неудачи сняты,
     * история попыток и сквозной номер сохранены; сообщение подтверждено.
     *
     * @return void
     */
    public function testMessageReturnsToSourceTopicWithFreshAttempt(): void
    {
        $producer = new FakeEventProducer();
        $this->source->push($this->deadLetter('vacancy.filtered', 'v-1', '{"vacancyId":"v-1"}', [
            InboundMessage::HEADER_ATTEMPT => '3',
            InboundMessage::HEADER_NOT_BEFORE => '1766000000',
            'error-code' => 'LetterRejected',
            'error-text' => 'письмо не прошло',
            'attempt-history' => '[{"attempt":3}]',
            InboundMessage::HEADER_CORRELATION_ID => '018f0000-0000-7000-8000-00000000c0de',
        ]));

        $report = (new DeadLetterReplayer($producer))->replay($this->source, 1);

        self::assertSame(1, $report->replayedCount);
        self::assertSame(0, $report->skippedCount);
        self::assertCount(1, $producer->sentMessages);
        $sent = $producer->sentMessages[0];
        self::assertSame('vacancy.filtered', $sent['topic']);
        self::assertSame('v-1', $sent['key']);
        self::assertSame('{"vacancyId":"v-1"}', $sent['body']);
        self::assertSame('1', $sent['headers'][InboundMessage::HEADER_ATTEMPT]);
        self::assertSame('[{"attempt":3}]', $sent['headers']['attempt-history']);
        self::assertSame('018f0000-0000-7000-8000-00000000c0de', $sent['headers'][InboundMessage::HEADER_CORRELATION_ID]);
        self::assertArrayNotHasKey(InboundMessage::HEADER_NOT_BEFORE, $sent['headers']);
        self::assertArrayNotHasKey(InboundMessage::HEADER_SOURCE_TOPIC, $sent['headers']);
        self::assertArrayNotHasKey('error-code', $sent['headers']);
        self::assertArrayNotHasKey('error-text', $sent['headers']);
        self::assertCount(1, $this->source->committed);
    }

    /**
     * Сообщение без исходного топика переиграть нельзя: пропускается, подтверждается, в счётчике пропущенных.
     *
     * @return void
     */
    public function testMessageWithoutSourceTopicIsSkipped(): void
    {
        $producer = new FakeEventProducer();
        $this->source->push(new InboundMessage('dlq.reply.send', 0, 5, 'r-1', '{}', []));

        $report = (new DeadLetterReplayer($producer))->replay($this->source, 1);

        self::assertSame(0, $report->replayedCount);
        self::assertSame(1, $report->skippedCount);
        self::assertSame([], $producer->sentMessages);
        self::assertCount(1, $this->source->committed);
    }

    /**
     * Если брокер не подтвердил отправку, сообщение остаётся неподтверждённым и исключение долетает до команды.
     *
     * @return void
     */
    public function testUndeliveredMessageStaysUncommitted(): void
    {
        $this->source->push($this->deadLetter('letter.generated', 'r-1', '{}', []));

        try {
            (new DeadLetterReplayer(new FakeEventProducer(brokerAvailable: false)))->replay($this->source, 1);
            self::fail('Ожидалось исключение отправки');
        } catch (EventPublishFailedException) {
            self::assertSame([], $this->source->committed);
        }
    }

    /**
     * Пустая очередь: после заданного числа пустых чтений подряд переигрывание заканчивается, источник закрывается.
     *
     * @return void
     */
    public function testEmptyQueueEndsAfterIdlePolls(): void
    {
        $report = (new DeadLetterReplayer(new FakeEventProducer()))->replay($this->source, 2);

        self::assertSame(0, $report->replayedCount);
        self::assertTrue($this->source->closed);
    }

    /**
     * Собирает сообщение из очереди необработанных.
     *
     * @param string $sourceTopic Исходный топик в заголовке
     * @param string $key Ключ
     * @param string $body Тело
     * @param array<string, string> $extraHeaders Прочие заголовки
     * @return InboundMessage Сообщение
     */
    private function deadLetter(string $sourceTopic, string $key, string $body, array $extraHeaders): InboundMessage
    {
        return new InboundMessage('dlq.letter.generate', 0, 7, $key, $body, $extraHeaders + [InboundMessage::HEADER_SOURCE_TOPIC => $sourceTopic]);
    }
}
