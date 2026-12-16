<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence;

use App\Shared\Domain\TransactionRunnerInterface;
use Doctrine\DBAL\Connection;
use Throwable;

/**
 * Транзакция вручную через подключение DBAL: beginTransaction / commit / rollBack.
 * Вложенный вызов (например, внутри внешней транзакции теста) идёт через savepoint.
 */
final class DbalTransactionRunner implements TransactionRunnerInterface
{
    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Выполняет работу в транзакции.
     *
     * @template TResult
     * @param callable(): TResult $work Работа внутри транзакции
     * @return TResult Значение, которое вернула работа
     * @throws Throwable Исключение из работы, после отката
     */
    #[\Override]
    public function run(callable $work): mixed
    {
        $this->connection->beginTransaction();
        try {
            $workResult = $work();
            $this->connection->commit();
        } catch (Throwable $failure) {
            $this->connection->rollBack();
            throw $failure;
        }

        return $workResult;
    }
}
