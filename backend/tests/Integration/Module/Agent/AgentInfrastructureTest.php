<?php

declare(strict_types=1);

namespace Tests\Integration\Module\Agent;

use App\Module\Agent\Infrastructure\KafkaLagReporter;
use App\Module\Agent\Infrastructure\RedisAgentState;
use App\Module\Agent\Infrastructure\RedisHeartbeatReader;
use App\Shared\Infrastructure\Kafka\KafkaEventProducer;
use App\Shared\Infrastructure\Redis\RedisConnectionFactory;
use App\Shared\Infrastructure\Redis\RedisHeartbeatReporter;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RdKafka\Conf;
use RdKafka\KafkaConsumer;
use RdKafka\TopicPartition;
use Redis;
use Tests\Support\FixedClock;

/**
 * Интеграционные тесты инфраструктуры помощника против настоящих Redis и Kafka.
 */
final class AgentInfrastructureTest extends TestCase
{
    private Redis $redis;

    private string $brokers;

    /**
     * Подключается к Redis и читает адрес брокера.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $redisUrl = $_SERVER['REDIS_URL'] ?? null;
        $brokers = $_SERVER['KAFKA_BROKERS'] ?? null;
        self::assertIsString($redisUrl);
        self::assertIsString($brokers);
        $this->redis = (new RedisConnectionFactory())->connect($redisUrl);
        $this->brokers = $brokers;
    }

    /**
     * Состояние помощника хранится в Redis: включение, выключение, момент последнего цикла.
     *
     * @return void
     */
    public function testAgentStateRoundTrip(): void
    {
        $keyPrefix = 'test-agent-' . bin2hex(random_bytes(4)) . ':';
        $clock = new FixedClock(new DateTimeImmutable('2026-12-16T10:00:00+00:00'));
        $state = new RedisAgentState($this->redis, $clock, $keyPrefix);

        self::assertFalse($state->isRunning());
        self::assertNull($state->lastCycleAt());

        $state->start();
        $state->recordCycle();
        self::assertTrue($state->isRunning());
        self::assertSame('2026-12-16T10:00:00+00:00', $state->lastCycleAt()?->format(DATE_ATOM));

        $state->stop();
        self::assertFalse($state->isRunning());

        $keys = $this->redis->keys($keyPrefix . '*');
        foreach (is_array($keys) ? $keys : [] as $key) {
            $this->redis->del($key);
        }
    }

    /**
     * Читатель находит сердцебиения, записанные писателем, и возвращает время удара.
     *
     * @return void
     */
    public function testHeartbeatReaderSeesBeats(): void
    {
        $processName = 'it-process-' . bin2hex(random_bytes(4));
        $beatMoment = new DateTimeImmutable('2026-12-16T10:00:00+00:00');
        (new RedisHeartbeatReporter($this->redis, new FixedClock($beatMoment)))->beat($processName);

        $heartbeats = (new RedisHeartbeatReader($this->redis))->readAll();

        $found = array_values(array_filter($heartbeats, static fn ($heartbeat): bool => $heartbeat->processName === $processName));
        self::assertCount(1, $found);
        self::assertSame($beatMoment->getTimestamp(), $found[0]->lastBeatAt->getTimestamp());

        $this->redis->del(RedisHeartbeatReporter::KEY_PREFIX . $processName);
    }

    /**
     * Отставание группы — сумма «конец раздела минус зафиксированная позиция» по разделам топика.
     *
     * @return void
     */
    public function testConsumerLagCountsUnconsumedMessages(): void
    {
        $groupId = 'it-group-' . bin2hex(random_bytes(4));
        $topic = 'vacancy.parsed';
        $this->commitCurrentEnd($groupId, $topic);

        $producer = new KafkaEventProducer($this->brokers);
        $producer->send($topic, 'lag-test-1', '{}', []);
        $producer->send($topic, 'lag-test-2', '{}', []);

        $lags = (new KafkaLagReporter($this->brokers, [$groupId => [$topic]], []))->consumerLags();

        self::assertCount(1, $lags);
        self::assertSame($groupId, $lags[0]->group);
        self::assertSame(2, $lags[0]->lag);
    }

    /**
     * Размер очереди необработанных — число сообщений в топике (конец минус начало).
     *
     * @return void
     */
    public function testDeadLetterSizeCountsMessages(): void
    {
        $topic = 'dlq.letter.generate';
        $reporter = new KafkaLagReporter($this->brokers, [], [$topic]);
        $sizeBefore = $reporter->deadLetterSizes()[0]->count;

        (new KafkaEventProducer($this->brokers))->send($topic, 'dlq-test', '{}', []);

        self::assertSame($sizeBefore + 1, $reporter->deadLetterSizes()[0]->count);
        self::assertSame($topic, $reporter->deadLetterSizes()[0]->topic);
    }

    /**
     * Фиксирует позицию группы на конце всех разделов топика: прошлые сообщения не считаются отставанием.
     *
     * @param string $groupId Имя группы
     * @param string $topic Топик
     * @return void
     */
    private function commitCurrentEnd(string $groupId, string $topic): void
    {
        $conf = new Conf();
        $conf->set('metadata.broker.list', $this->brokers);
        $conf->set('group.id', $groupId);
        $conf->set('enable.auto.commit', 'false');
        $consumer = new KafkaConsumer($conf);
        $topicMetadata = $consumer->getMetadata(false, $consumer->newTopic($topic), 10000)->getTopics();

        $partitionsToCommit = [];
        foreach ($topicMetadata as $metadata) {
            foreach ($metadata->getPartitions() as $partitionMetadata) {
                $low = 0;
                $high = 0;
                $consumer->queryWatermarkOffsets($topic, $partitionMetadata->getId(), $low, $high, 10000);
                /** @psalm-suppress RedundantConditionGivenDocblockType */
                assert(is_int($high));
                $partitionsToCommit[] = new TopicPartition($topic, $partitionMetadata->getId(), $high);
            }
        }
        $consumer->commit($partitionsToCommit);
    }
}
