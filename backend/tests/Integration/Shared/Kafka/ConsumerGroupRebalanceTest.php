<?php

declare(strict_types=1);

namespace Tests\Integration\Shared\Kafka;

use App\Shared\Infrastructure\Kafka\RdKafkaMessageSource;
use App\Shared\Infrastructure\SystemClock;
use Psr\Log\NullLogger;
use PHPUnit\Framework\TestCase;
use RdKafka\Conf;
use RdKafka\Producer;

/**
 * Интеграционный тест против настоящего Kafka (учебный план п. 4): два живых получателя одной группы
 * делят разделы топика, а при появлении второго получателя перераспределение идёт постепенно (cooperative-sticky):
 * первый получатель сначала владел обоими разделами и отдал один, не останавливая работы на втором.
 *
 * Используется топик agent.events (два раздела), который приложение не читает; группа теста уникальна, а сообщения
 * отличаются ключом-меткой теста, поэтому чужие сообщения топика тесту не мешают. Сообщения кладутся в разделы явно,
 * по одному в каждый на каждом круге, и по кругам видно, кто из получателей читает какой раздел.
 */
final class ConsumerGroupRebalanceTest extends TestCase
{
    private const string TOPIC = 'agent.events';

    private const array PARTITIONS = [0, 1];

    /** Сколько секунд даём группе на каждую стадию: вступление первого получателя и передачу раздела второму. */
    private const int STAGE_DEADLINE_SECONDS = 60;

    private string $brokers;

    private string $groupId;

    private string $runMarker;

    private Producer $producer;

    /**
     * Готовит уникальные группу и метку теста и отправителя в явные разделы.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $brokers = $_SERVER['KAFKA_BROKERS'] ?? null;
        self::assertIsString($brokers);
        $this->brokers = $brokers;
        $this->groupId = 'it-rebalance-' . bin2hex(random_bytes(4));
        $this->runMarker = 'rb-' . bin2hex(random_bytes(4)) . '-';

        $conf = new Conf();
        $conf->set('metadata.broker.list', $this->brokers);
        $this->producer = new Producer($conf);
    }

    /**
     * Один получатель владеет обоими разделами; после вступления второго каждый читает ровно один раздел, разные.
     *
     * @return void
     */
    public function testSecondConsumerOfSameGroupTakesOverOnePartition(): void
    {
        $first = $this->newSource();
        $second = null;

        try {
            $alonePartitions = $this->waitForRound([$first], fn (array $partitionsByConsumer): bool => count($partitionsByConsumer[0]) === 2);
            self::assertSame([0, 1], $alonePartitions[0], 'один получатель группы читает оба раздела');

            $second = $this->newSource();
            $sharedPartitions = $this->waitForStableSplit($first, $second);

            self::assertCount(1, $sharedPartitions[0], 'первый получатель отдал один раздел');
            self::assertCount(1, $sharedPartitions[1], 'второй получатель получил один раздел');
            self::assertSame(self::PARTITIONS, $this->sorted(array_merge($sharedPartitions[0], $sharedPartitions[1])), 'вместе они читают все разделы, без пересечений');
        } finally {
            $first->close();
            $second?->close();
        }
    }

    /**
     * Крутит круги, пока два получателя не получат по одному разному разделу два круга подряд.
     *
     * @param RdKafkaMessageSource $first Первый получатель
     * @param RdKafkaMessageSource $second Второй получатель
     * @return list<list<int>> Разделы, прочитанные каждым получателем на последнем круге
     */
    private function waitForStableSplit(RdKafkaMessageSource $first, RdKafkaMessageSource $second): array
    {
        $cleanRounds = 0;
        $deadline = microtime(true) + (float) self::STAGE_DEADLINE_SECONDS;
        /** @var list<list<int>> $lastRound */
        $lastRound = [[], []];

        while (microtime(true) < $deadline) {
            $lastRound = $this->runRound([$first, $second]);
            $isSplit = count($lastRound) === 2 && count($lastRound[0]) === 1 && count($lastRound[1]) === 1 && $lastRound[0] !== $lastRound[1];
            $cleanRounds = $isSplit ? $cleanRounds + 1 : 0;
            if ($cleanRounds === 2) {
                return $lastRound;
            }
        }

        self::fail(sprintf(
            'Разделы не поделились между двумя получателями за %d с; последний круг (разделы первого | второго): %s | %s',
            self::STAGE_DEADLINE_SECONDS,
            implode(',', $lastRound[0] ?? []),
            implode(',', $lastRound[1] ?? []),
        ));
    }

    /**
     * Крутит круги, пока условие не выполнится.
     *
     * @param list<RdKafkaMessageSource> $sources Получатели
     * @param callable(list<list<int>>): bool $isReached Условие по разделам каждого получателя за круг
     * @return list<list<int>> Разделы каждого получателя на круге, где условие выполнено
     */
    private function waitForRound(array $sources, callable $isReached): array
    {
        $deadline = microtime(true) + (float) self::STAGE_DEADLINE_SECONDS;
        while (microtime(true) < $deadline) {
            $round = $this->runRound($sources);
            if ($isReached($round)) {
                return $round;
            }
        }

        self::fail('Условие не выполнено за ' . self::STAGE_DEADLINE_SECONDS . ' с');
    }

    /**
     * Один круг: по сообщению в каждый раздел, затем чтение всеми получателями и подтверждение прочитанного.
     *
     * @param list<RdKafkaMessageSource> $sources Получатели
     * @return list<list<int>> Для каждого получателя — отсортированные разделы, из которых он прочитал сообщения этого круга
     */
    private function runRound(array $sources): array
    {
        $roundKey = $this->runMarker . bin2hex(random_bytes(3));
        foreach (self::PARTITIONS as $partition) {
            $this->producer->newTopic(self::TOPIC)->produce($partition, 0, '{}', $roundKey . '-p' . $partition);
        }
        $this->producer->flush(10000);

        /** @var array<int, list<int>> $partitionsOfMessages Разделы прочитанных за круг сообщений по номерам получателей */
        $partitionsOfMessages = array_fill_keys(array_keys($sources), []);
        $readUntil = microtime(true) + 1.5;
        while (microtime(true) < $readUntil) {
            foreach ($sources as $consumerNumber => $source) {
                $message = $source->poll(200);
                if ($message === null) {
                    continue;
                }
                if (!str_starts_with($message->key, $this->runMarker)) {
                    continue;
                }
                $partitionsOfMessages[$consumerNumber][] = $message->partition;
                $source->commit($message);
            }
        }

        return array_values(array_map(
            fn (array $partitions): array => $this->sorted(array_values(array_unique($partitions))),
            $partitionsOfMessages,
        ));
    }

    /**
     * Создаёт получателя тестовой группы.
     *
     * @return RdKafkaMessageSource Получатель
     */
    private function newSource(): RdKafkaMessageSource
    {
        return new RdKafkaMessageSource($this->brokers, $this->groupId, [self::TOPIC], new SystemClock(), new NullLogger());
    }

    /**
     * Сортирует номера разделов.
     *
     * @param list<int> $partitions Номера разделов
     * @return list<int> Те же номера по возрастанию
     */
    private function sorted(array $partitions): array
    {
        sort($partitions);

        return $partitions;
    }
}
