<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Shared\Domain\TransactionRunnerInterface;

/**
 * Транзакция для unit-тестов: просто выполняет работу, без базы.
 */
final class ImmediateTransactionRunner implements TransactionRunnerInterface
{
    /**
     * Выполняет работу сразу.
     *
     * @template TResult
     * @param callable(): TResult $work Работа внутри «транзакции»
     * @return TResult Результат работы
     */
    #[\Override]
    public function run(callable $work): mixed
    {
        return $work();
    }
}
