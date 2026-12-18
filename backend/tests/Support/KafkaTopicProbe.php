<?php

declare(strict_types=1);

namespace Tests\Support;

use RdKafka\Conf;
use RdKafka\Consumer;
use RdKafka\ConsumerTopic;
use RdKafka\Message;

/**
 * Читатель топика для интеграционных тестов.
 *
 * Запоминает конец топика при создании, поэтому видит только сообщения,
 * записанные после этого момента, и не зависит от старого содержимого.
 */
final class KafkaTopicProbe
{
    private const int PARTITION_SCAN_LIMIT = 8;

    private Consumer $consumer;

    private ConsumerTopic $topic;

    /** @var list<int> */
    private array $partitions = [];

    /**
     * @param string $brokers Адрес брокера kafka:9092
     * @param string $topicName Имя топика
     */
    public function __construct(string $brokers, string $topicName)
    {
        $conf = new Conf();
        $conf->set('metadata.broker.list', $brokers);
        $this->consumer = new Consumer($conf);
        $this->topic = $this->consumer->newTopic($topicName);

        $metadata = $this->consumer->getMetadata(false, $this->topic, 10000);
        foreach ($metadata->getTopics() as $topicMetadata) {
            foreach ($topicMetadata->getPartitions() as $partitionMetadata) {
                $partition = $partitionMetadata->getId();
                if (count($this->partitions) >= self::PARTITION_SCAN_LIMIT) {
                    break;
                }
                $lowOffset = 0;
                $highOffset = 0;
                $this->consumer->queryWatermarkOffsets($topicName, $partition, $lowOffset, $highOffset, 10000);
                /** @psalm-suppress RedundantConditionGivenDocblockType */
                assert(is_int($highOffset));
                $this->topic->consumeStart($partition, $highOffset);
                $this->partitions[] = $partition;
            }
        }
    }

    /**
     * Читает сообщения с заданным ключом, пока не пройдёт отведённое время.
     *
     * @param string $messageKey Ключ искомых сообщений
     * @param int $waitMilliseconds Сколько ждать сообщений, миллисекунд
     * @return list<Message> Найденные сообщения с этим ключом
     */
    public function collectByKey(string $messageKey, int $waitMilliseconds): array
    {
        $found = [];
        $deadline = microtime(true) + (float) $waitMilliseconds / 1000.0;
        while (microtime(true) < $deadline) {
            foreach ($this->partitions as $partition) {
                $message = $this->topic->consume($partition, 200);
                // consume() возвращает null, если за отведённое время сообщений нет.
                if ($message !== null && $message->err === RD_KAFKA_RESP_ERR_NO_ERROR && $message->key === $messageKey) {
                    $found[] = $message;
                }
            }
        }

        foreach ($this->partitions as $partition) {
            $this->topic->consumeStop($partition);
        }

        return $found;
    }
}
