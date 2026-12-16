<?php

declare(strict_types=1);

namespace Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Основа интеграционных тестов с настоящей базой PostgreSQL.
 *
 * Каждый тест выполняется внутри внешней транзакции, которая откатывается в конце:
 * тесты не оставляют следов в базе и не мешают друг другу (TZ 7.1).
 * База тестового окружения имеет суффикс _test и создаётся командой make test-db.
 */
abstract class IntegrationTestCase extends KernelTestCase
{
    protected EntityManagerInterface $entityManager;

    protected Connection $connection;

    /**
     * Поднимает ядро и открывает внешнюю транзакцию.
     *
     * @return void
     */
    protected function setUp(): void
    {
        self::bootKernel();
        $doctrine = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $doctrine);
        $entityManager = $doctrine->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $this->entityManager = $entityManager;
        $this->connection = $entityManager->getConnection();
        $this->connection->beginTransaction();
    }

    /**
     * Откатывает всё, что записал тест, и закрывает ядро.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->entityManager->clear();
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        parent::tearDown();
    }

    /**
     * Создаёт пользователя-владельца для проверок, которым нужен внешний ключ на users.
     *
     * @return string UUID созданного пользователя
     */
    protected function insertUser(): string
    {
        $userId = Uuid::v7()->toRfc4122();
        $this->connection->insert('users', ['id' => $userId, 'email' => $userId . '@test.local']);

        return $userId;
    }

    /**
     * Выполняет запрос и возвращает единственное значение как строку.
     *
     * @param string $sql SQL-запрос с одним столбцом в одной строке
     * @return string Значение, приведённое к строке
     */
    protected function fetchText(string $sql): string
    {
        $value = $this->connection->fetchOne($sql);
        self::assertTrue(is_scalar($value), 'запрос не вернул скалярное значение');

        return (string) $value;
    }

    /**
     * Выполняет запрос и возвращает единственное значение как целое.
     *
     * @param string $sql SQL-запрос с одним столбцом в одной строке
     * @return int Значение, приведённое к целому
     */
    protected function fetchInteger(string $sql): int
    {
        return (int) $this->fetchText($sql);
    }
}
