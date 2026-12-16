<?php

declare(strict_types=1);

namespace Tests\Integration\Shared\Outbox;

use App\Shared\Infrastructure\Outbox\LeaseClaimRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Настоящая гонка двух отправителей: два отдельных подключения к базе.
 *
 * Первая копия захватывает пачку внутри открытой транзакции (строки заблокированы до её конца),
 * вторая в это время должна получить другие строки, а не ждать и не захватить те же (FOR UPDATE SKIP LOCKED).
 * Данные фиксируются в базе, поэтому тест сам их удаляет в конце.
 */
final class ConcurrentClaimTest extends KernelTestCase
{
    private Connection $firstPublisher;

    private Connection $secondPublisher;

    private string $marker;

    /**
     * Открывает два независимых подключения и записывает четыре события с общей меткой.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        self::bootKernel();
        $doctrine = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $doctrine);
        $connection = $doctrine->getConnection();
        self::assertInstanceOf(Connection::class, $connection);
        /** @psalm-suppress InternalMethod getParams нужен, чтобы открыть второе подключение к той же базе */
        $connectionParams = $connection->getParams();

        $this->firstPublisher = $this->openConnection($connectionParams);
        $this->secondPublisher = $this->openConnection($connectionParams);
        // Если бы вторая копия ждала блокировку, тест упал бы по таймауту, а не завис.
        $this->secondPublisher->executeStatement("SET lock_timeout = '2s'");

        $this->marker = 'concurrent-' . bin2hex(random_bytes(4));
        $this->firstPublisher->executeStatement('DELETE FROM outbox_events WHERE published = FALSE');
        for ($index = 0; $index < 4; ++$index) {
            $this->firstPublisher->executeStatement(
                "INSERT INTO outbox_events (id, aggregate_type, aggregate_id, event_type, topic, payload, created_at)
                 VALUES (:id, 'test', :aggregateId, 'test.event', 'vacancy.parsed', CAST(:payload AS jsonb), NOW() + (:shift || ' seconds')::interval)",
                [
                    'id' => Uuid::v7()->toRfc4122(),
                    'aggregateId' => Uuid::v7()->toRfc4122(),
                    'payload' => json_encode(['messageKey' => $this->marker . '-' . $index, 'correlationId' => Uuid::v7()->toRfc4122(), 'data' => []], JSON_THROW_ON_ERROR),
                    'shift' => $index,
                ],
            );
        }
    }

    /**
     * Убирает записанные события.
     *
     * @return void
     */
    #[\Override]
    protected function tearDown(): void
    {
        if ($this->firstPublisher->isTransactionActive()) {
            $this->firstPublisher->rollBack();
        }
        $this->firstPublisher->executeStatement('DELETE FROM outbox_events WHERE aggregate_type = :type', ['type' => 'test']);
        parent::tearDown();
    }

    /**
     * Пока первая копия держит блокировки захваченных строк, вторая получает остальные, без пересечений и без ожидания.
     *
     * @return void
     */
    public function testSecondPublisherSkipsRowsLockedByFirst(): void
    {
        $this->firstPublisher->beginTransaction();
        $firstBatch = (new LeaseClaimRepository($this->firstPublisher))->claimBatch('publisher-a', 2);

        $secondBatch = (new LeaseClaimRepository($this->secondPublisher))->claimBatch('publisher-b', 2);

        $firstIds = array_map(static fn ($event): string => $event->id, $firstBatch);
        $secondIds = array_map(static fn ($event): string => $event->id, $secondBatch);
        self::assertCount(2, $firstBatch);
        self::assertCount(2, $secondBatch);
        self::assertSame([], array_intersect($firstIds, $secondIds));
        self::assertSame(1, $secondBatch[0]->attempts, 'каждое событие захвачено ровно один раз');
        $this->firstPublisher->rollBack();
    }

    /**
     * Открывает отдельное подключение к той же базе, что и у ядра.
     *
     * @param array<array-key, mixed> $connectionParams Параметры подключения ядра
     * @return Connection Новое подключение со своей сессией PostgreSQL
     */
    private function openConnection(array $connectionParams): Connection
    {
        $stringParams = [];
        foreach (['host', 'user', 'password', 'dbname'] as $key) {
            self::assertIsString($connectionParams[$key] ?? null, 'нет параметра подключения ' . $key);
            $stringParams[$key] = $connectionParams[$key];
        }
        $port = $connectionParams['port'] ?? 5432;
        self::assertIsInt($port);

        return DriverManager::getConnection([
            'driver' => 'pdo_pgsql',
            'host' => $stringParams['host'],
            'port' => $port,
            'user' => $stringParams['user'],
            'password' => $stringParams['password'],
            'dbname' => $stringParams['dbname'],
        ]);
    }
}
