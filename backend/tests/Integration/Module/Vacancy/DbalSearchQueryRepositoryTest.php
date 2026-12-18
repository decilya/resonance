<?php

declare(strict_types=1);

namespace Tests\Integration\Module\Vacancy;

use App\Module\Vacancy\Infrastructure\DbalSearchQueryRepository;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\Uid\Uuid;
use Tests\Integration\IntegrationTestCase;

/**
 * Интеграционный тест хранилища поисковых фраз против настоящего PostgreSQL.
 */
final class DbalSearchQueryRepositoryTest extends IntegrationTestCase
{
    /**
     * Возвращаются только включённые фразы, в порядке добавления.
     *
     * @return void
     */
    public function testOnlyActiveQueriesAreReturnedInOrder(): void
    {
        $userId = $this->insertUser();
        // Фразы теста изолированы транзакцией; чужие фразы из базы отсекаем по владельцу.
        $firstId = $this->insertQuery($userId, 'php symfony', true);
        $this->insertQuery($userId, 'выключенная', false);
        $secondId = $this->insertQuery($userId, 'backend kafka', true);

        $queries = (new DbalSearchQueryRepository($this->connection))->findActive();

        $ownIds = array_map(
            static fn ($searchQuery): string => $searchQuery->id,
            array_values(array_filter($queries, static fn ($searchQuery): bool => in_array($searchQuery->queryText, ['php symfony', 'backend kafka', 'выключенная'], true))),
        );
        self::assertSame([$firstId, $secondId], $ownIds);
    }

    /**
     * Повторное добавление той же фразы не создаёт вторую строку и включает выключенную; удалять можно только свою фразу.
     *
     * @return void
     */
    public function testAddIsIdempotentCountsAndDeletesOnlyOwn(): void
    {
        $userId = $this->insertUser();
        $otherUserId = $this->insertUser();
        $repository = new DbalSearchQueryRepository($this->connection);
        $disabledId = $this->insertQuery($userId, 'выключенная', false);

        $first = $repository->add($userId, 'php symfony');
        $second = $repository->add($userId, 'php symfony');
        $reenabled = $repository->add($userId, 'выключенная');

        self::assertSame($first->id, $second->id);
        self::assertSame($disabledId, $reenabled->id);
        self::assertSame(2, $repository->countActive($userId));
        self::assertSame(0, $repository->countActive($otherUserId));
        self::assertFalse($repository->delete($otherUserId, $first->id));
        self::assertTrue($repository->delete($userId, $first->id));
        self::assertFalse($repository->delete($userId, $first->id));
        self::assertSame(1, $repository->countActive($userId));
    }

    /**
     * Вставляет поисковую фразу.
     *
     * @param string $userId Владелец
     * @param string $queryText Текст фразы
     * @param bool $isActive Включена ли
     * @return string UUID фразы
     */
    private function insertQuery(string $userId, string $queryText, bool $isActive): string
    {
        $queryId = Uuid::v7()->toRfc4122();
        $this->connection->executeStatement(
            'INSERT INTO search_queries (id, user_id, query_text, is_active) VALUES (:id, :userId, :queryText, :isActive)',
            ['id' => $queryId, 'userId' => $userId, 'queryText' => $queryText, 'isActive' => $isActive],
            ['isActive' => ParameterType::BOOLEAN],
        );

        return $queryId;
    }
}
