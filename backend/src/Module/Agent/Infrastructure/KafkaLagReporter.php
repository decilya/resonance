<?php

declare(strict_types=1);

namespace App\Module\Agent\Infrastructure;

use App\Module\Agent\Application\ConsumerLag;
use App\Module\Agent\Application\DeadLetterSize;
use App\Module\Agent\Application\KafkaLagReporterInterface;
use RdKafka\Conf;
use RdKafka\Consumer;
use RdKafka\KafkaConsumer;
use RdKafka\TopicPartition;

/**
 * Отставание групп получателей и размер очередей необработанных по данным брокера (TZ 5.6).
 *
 * Отставание раздела — конец раздела минус позиция, зафиксированная группой; если группа
 * ещё ничего не фиксировала, отставанием считается весь раздел. Сумма по разделам и топикам группы.
 */
final class KafkaLagReporter implements KafkaLagReporterInterface
{
    /** Таймаут запросов к брокеру, миллисекунд. */
    private const TIMEOUT_MS = 10000;

    /**
     * @param string $brokers Адреса брокеров через запятую
     * @param array<string, list<string>> $topicsByGroup Топики каждой группы получателей
     * @param list<string> $deadLetterTopics Топики очередей необработанных
     */
    public function __construct(
        private readonly string $brokers,
        private readonly array $topicsByGroup,
        private readonly array $deadLetterTopics,
    ) {
    }

    /**
     * Считает отставание каждой группы.
     *
     * @return list<ConsumerLag> Отставания по группам
     */
    #[\Override]
    public function consumerLags(): array
    {
        $lags = [];
        foreach ($this->topicsByGroup as $group => $topics) {
            $conf = new Conf();
            $conf->set('metadata.broker.list', $this->brokers);
            $conf->set('group.id', $group);
            $conf->set('enable.auto.commit', 'false');
            $consumer = new KafkaConsumer($conf);

            $groupLag = 0;
            foreach ($topics as $topic) {
                $groupLag += $this->topicLag($consumer, $topic);
            }
            $lags[] = new ConsumerLag($group, $groupLag);
        }

        return $lags;
    }

    /**
     * Считает размер каждой очереди необработанных.
     *
     * @return list<DeadLetterSize> Размеры очередей
     */
    #[\Override]
    public function deadLetterSizes(): array
    {
        $conf = new Conf();
        $conf->set('metadata.broker.list', $this->brokers);
        $consumer = new Consumer($conf);

        $sizes = [];
        foreach ($this->deadLetterTopics as $topic) {
            $size = 0;
            foreach ($this->partitionsOf($consumer, $topic) as $partition) {
                [$low, $high] = $this->watermarks($consumer, $topic, $partition);
                $size += $high - $low;
            }
            $sizes[] = new DeadLetterSize($topic, $size);
        }

        return $sizes;
    }

    /**
     * Отставание группы по одному топику.
     *
     * @param KafkaConsumer $consumer Потребитель с именем группы
     * @param string $topic Топик
     * @return int Сообщений, ещё не обработанных группой
     */
    private function topicLag(KafkaConsumer $consumer, string $topic): int
    {
        $partitions = [];
        foreach ($consumer->getMetadata(false, $consumer->newTopic($topic), self::TIMEOUT_MS)->getTopics() as $topicMetadata) {
            foreach ($topicMetadata->getPartitions() as $partitionMetadata) {
                $partitions[] = new TopicPartition($topic, $partitionMetadata->getId());
            }
        }

        /** @var list<TopicPartition> $committedPartitions */
        $committedPartitions = $consumer->getCommittedOffsets($partitions, self::TIMEOUT_MS);

        $lag = 0;
        foreach ($committedPartitions as $committed) {
            $low = 0;
            $high = 0;
            $consumer->queryWatermarkOffsets($topic, $committed->getPartition(), $low, $high, self::TIMEOUT_MS);
            // По стабу PHPStan out-параметры — mixed, по стабу Psalm — int: проверка нужна одному из анализаторов.
            /** @psalm-suppress RedundantConditionGivenDocblockType */
            assert(is_int($low) && is_int($high));
            // Отрицательная позиция — группа ничего не фиксировала: отставание весь раздел.
            $position = $committed->getOffset() >= 0 ? $committed->getOffset() : $low;
            $lag += max(0, $high - $position);
        }

        return $lag;
    }

    /**
     * Номера разделов топика.
     *
     * @param Consumer $consumer Низкоуровневый потребитель
     * @param string $topic Топик
     * @return list<int> Номера разделов
     */
    private function partitionsOf(Consumer $consumer, string $topic): array
    {
        $partitions = [];
        foreach ($consumer->getMetadata(false, $consumer->newTopic($topic), self::TIMEOUT_MS)->getTopics() as $topicMetadata) {
            foreach ($topicMetadata->getPartitions() as $partitionMetadata) {
                $partitions[] = $partitionMetadata->getId();
            }
        }

        return $partitions;
    }

    /**
     * Начало и конец раздела.
     *
     * @param Consumer $consumer Низкоуровневый потребитель
     * @param string $topic Топик
     * @param int $partition Номер раздела
     * @return array{int, int} Нижняя и верхняя границы
     */
    private function watermarks(Consumer $consumer, string $topic, int $partition): array
    {
        $low = 0;
        $high = 0;
        $consumer->queryWatermarkOffsets($topic, $partition, $low, $high, self::TIMEOUT_MS);
        /** @psalm-suppress RedundantConditionGivenDocblockType */
        assert(is_int($low) && is_int($high));

        return [$low, $high];
    }
}
