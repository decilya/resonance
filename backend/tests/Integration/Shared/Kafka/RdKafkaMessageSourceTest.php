<?php

declare(strict_types=1);

namespace Tests\Integration\Shared\Kafka;

use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Infrastructure\Kafka\KafkaEventProducer;
use App\Shared\Infrastructure\Kafka\RdKafkaMessageSource;
use App\Shared\Infrastructure\SystemClock;
use Psr\Log\NullLogger;
use PHPUnit\Framework\TestCase;
use RdKafka\Conf;
use RdKafka\KafkaConsumer;
use RdKafka\TopicPartition;

/**
 * Интеграционные тесты источника сообщений против настоящего Kafka (TZ 5.3, учебный план п. 3 и 9):
 * подтверждение вручную, повторная доставка неподтверждённого, отсрочка сообщения.
 *
 * Используется топик agent.events, который приложение не читает; группа каждого теста уникальна
 * и начинается с конца топика, поэтому старые сообщения тесту не мешают.
 */
final class RdKafkaMessageSourceTest extends TestCase
{
    private const string TOPIC = 'agent.events';

    private const int POLL_DEADLINE_SECONDS = 30;

    private string $brokers;

    private string $groupId;

    private string $keyPrefix;

    /**
     * Готовит уникальные группу и префикс ключей, ставит группу на конец топика.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $brokers = $_SERVER['KAFKA_BROKERS'] ?? null;
        self::assertIsString($brokers);
        $this->brokers = $brokers;
        $this->groupId = 'it-source-' . bin2hex(random_bytes(4));
        $this->keyPrefix = 'src-' . bin2hex(random_bytes(4)) . '-';
        $this->commitCurrentEnd();
    }

    /**
     * Неподтверждённое сообщение прочитается заново (остановка посреди обработки не теряет сообщение),
     * подтверждённое — нет.
     *
     * @return void
     */
    public function testUncommittedMessageIsRedeliveredAndCommittedOneIsNot(): void
    {
        $producer = new KafkaEventProducer($this->brokers);
        $producer->send(self::TOPIC, $this->keyPrefix . '1', '{"n":1}', ['correlation-id' => 'x']);
        $producer->send(self::TOPIC, $this->keyPrefix . '2', '{"n":2}', []);

        $firstRun = $this->newSource();
        $received = $this->collect($firstRun, 2);
        self::assertSame([$this->keyPrefix . '1', $this->keyPrefix . '2'], $this->sortedKeys($received));
        self::assertSame('x', $this->byKey($received, $this->keyPrefix . '1')->headers['correlation-id']);
        // Процесс «падает» после обработки первого сообщения: подтверждено только оно.
        $firstRun->commit($this->byKey($received, $this->keyPrefix . '1'));
        $firstRun->close();

        $secondRun = $this->newSource();
        $redelivered = $this->collect($secondRun, 1);
        $secondRun->close();

        self::assertSame([$this->keyPrefix . '2'], $this->sortedKeys($redelivered));
    }

    /**
     * Отложенное сообщение не отдаётся, пока срок не пришёл, и возвращается после него; раздел при этом приостановлен.
     *
     * @return void
     */
    public function testDeferredMessageReturnsAfterItsTime(): void
    {
        (new KafkaEventProducer($this->brokers))->send(self::TOPIC, $this->keyPrefix . 'late', '{}', []);
        $source = $this->newSource();
        $message = $this->collect($source, 1)[0];

        $source->deferUntil($message, time() + 3);
        self::assertNull($source->poll(500), 'до срока сообщение не возвращается');

        $returned = $this->pollUntilMessage($source, 15);
        $source->close();

        self::assertNotNull($returned);
        self::assertSame($message->offset, $returned->offset);
        self::assertSame($this->keyPrefix . 'late', $returned->key);
    }

    /**
     * Читает из источника, пока не придёт первое сообщение или не кончится время.
     *
     * @param RdKafkaMessageSource $source Источник
     * @param int $seconds Сколько секунд ждать
     * @return InboundMessage|null Первое сообщение либо null, если время вышло
     */
    private function pollUntilMessage(RdKafkaMessageSource $source, int $seconds): ?InboundMessage
    {
        $deadline = microtime(true) + (float) $seconds;
        while (microtime(true) < $deadline) {
            $message = $source->poll(500);
            if ($message !== null) {
                return $message;
            }
        }

        return null;
    }

    /**
     * Создаёт источник на тестовую группу.
     *
     * @return RdKafkaMessageSource Источник
     */
    private function newSource(): RdKafkaMessageSource
    {
        return new RdKafkaMessageSource($this->brokers, $this->groupId, [self::TOPIC], new SystemClock(), new NullLogger());
    }

    /**
     * Читает из источника, пока не наберёт нужное число сообщений с ключами этого теста.
     *
     * @param RdKafkaMessageSource $source Источник
     * @param int $expectedCount Сколько сообщений ждать
     * @return list<InboundMessage> Прочитанные сообщения
     */
    private function collect(RdKafkaMessageSource $source, int $expectedCount): array
    {
        $collected = [];
        $deadline = microtime(true) + (float) self::POLL_DEADLINE_SECONDS;
        while (count($collected) < $expectedCount && microtime(true) < $deadline) {
            $message = $source->poll(1000);
            if ($message !== null && str_starts_with($message->key, $this->keyPrefix)) {
                $collected[] = $message;
            }
        }
        self::assertCount($expectedCount, $collected, 'сообщения не получены за отведённое время');

        return $collected;
    }

    /**
     * Отсортированные ключи сообщений.
     *
     * @param list<InboundMessage> $messages Сообщения
     * @return list<string> Ключи
     */
    private function sortedKeys(array $messages): array
    {
        $keys = array_map(static fn (InboundMessage $message): string => $message->key, $messages);
        sort($keys);

        return $keys;
    }

    /**
     * Находит сообщение по ключу.
     *
     * @param list<InboundMessage> $messages Сообщения
     * @param string $key Ключ
     * @return InboundMessage Найденное сообщение
     */
    private function byKey(array $messages, string $key): InboundMessage
    {
        foreach ($messages as $message) {
            if ($message->key === $key) {
                return $message;
            }
        }
        self::fail('нет сообщения с ключом ' . $key);
    }

    /**
     * Фиксирует позицию тестовой группы на конце всех разделов топика.
     *
     * @return void
     */
    private function commitCurrentEnd(): void
    {
        $conf = new Conf();
        $conf->set('metadata.broker.list', $this->brokers);
        $conf->set('group.id', $this->groupId);
        $conf->set('enable.auto.commit', 'false');
        $consumer = new KafkaConsumer($conf);

        $positions = [];
        foreach ($consumer->getMetadata(false, $consumer->newTopic(self::TOPIC), 10000)->getTopics() as $topicMetadata) {
            foreach ($topicMetadata->getPartitions() as $partitionMetadata) {
                $low = 0;
                $high = 0;
                $consumer->queryWatermarkOffsets(self::TOPIC, $partitionMetadata->getId(), $low, $high, 10000);
                /** @psalm-suppress RedundantConditionGivenDocblockType */
                assert(is_int($high));
                $positions[] = new TopicPartition(self::TOPIC, $partitionMetadata->getId(), $high);
            }
        }
        $consumer->commit($positions);
        $consumer->close();
    }
}
