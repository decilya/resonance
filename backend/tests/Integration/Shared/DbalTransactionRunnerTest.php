<?php

declare(strict_types=1);

namespace Tests\Integration\Shared;

use App\Shared\Infrastructure\Persistence\DbalTransactionRunner;
use RuntimeException;
use Tests\Integration\IntegrationTestCase;

/**
 * Тесты ручной транзакции: успех фиксирует изменения, исключение откатывает всё.
 */
final class DbalTransactionRunnerTest extends IntegrationTestCase
{
    /**
     * Исключение внутри работы откатывает записи и пробрасывается наверх.
     *
     * @return void
     */
    public function testExceptionRollsBackWork(): void
    {
        $runner = new DbalTransactionRunner($this->connection);
        $email = 'rollback-' . bin2hex(random_bytes(4)) . '@test.local';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('сбой посреди работы');

        try {
            $runner->run(function () use ($email): void {
                $this->connection->insert('users', ['email' => $email]);
                throw new RuntimeException('сбой посреди работы');
            });
        } finally {
            // К этому моменту транзакция откатана, а исключение ещё летит наверх.
            self::assertSame(0, $this->fetchInteger("SELECT COUNT(*) FROM users WHERE email = '" . $email . "'"));
        }
    }

    /**
     * Успешная работа остаётся в базе.
     *
     * @return void
     */
    public function testSuccessfulWorkIsKept(): void
    {
        $runner = new DbalTransactionRunner($this->connection);
        $email = 'commit-' . bin2hex(random_bytes(4)) . '@test.local';

        $runner->run(function () use ($email): void {
            $this->connection->insert('users', ['email' => $email]);
        });

        self::assertSame(1, $this->fetchInteger("SELECT COUNT(*) FROM users WHERE email = '" . $email . "'"));
    }

    /**
     * Транзакция возвращает результат работы: вызывающему не нужны переменные по ссылке.
     *
     * @return void
     */
    public function testReturnsWorkResult(): void
    {
        $runner = new DbalTransactionRunner($this->connection);

        self::assertSame(42, $runner->run(static fn (): int => 42));
    }
}
