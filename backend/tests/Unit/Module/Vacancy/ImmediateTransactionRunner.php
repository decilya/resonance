<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Vacancy;

use App\Shared\Domain\TransactionRunnerInterface;

/**
 * Транзакция для unit-тестов: просто выполняет работу, без базы.
 */
final class ImmediateTransactionRunner implements TransactionRunnerInterface
{
    /**
     * Выполняет работу сразу.
     *
     * @param callable(): void $work Работа внутри «транзакции»
     * @return void
     */
    public function run(callable $work): void
    {
        $work();
    }
}
