<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Граница транзакции для обработчиков: всё, что выполнено внутри, фиксируется вместе или откатывается вместе.
 */
interface TransactionRunnerInterface
{
    /**
     * Выполняет работу в одной транзакции и возвращает её результат. При исключении всё откатывается,
     * исключение пробрасывается.
     *
     * @template TResult
     * @param callable(): TResult $work Работа внутри транзакции
     * @return TResult Значение, которое вернула работа
     */
    public function run(callable $work): mixed;
}
