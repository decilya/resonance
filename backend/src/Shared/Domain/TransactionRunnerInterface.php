<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Граница транзакции для обработчиков: всё, что выполнено внутри, фиксируется вместе или откатывается вместе.
 */
interface TransactionRunnerInterface
{
    /**
     * Выполняет работу в одной транзакции. При исключении всё откатывается, исключение пробрасывается.
     *
     * @param callable(): void $work Работа внутри транзакции
     * @return void
     */
    public function run(callable $work): void;
}
