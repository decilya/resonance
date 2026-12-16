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

        try {
            $runner->run(function () use ($email): void {
                $this->connection->insert('users', ['email' => $email]);
                throw new RuntimeException('сбой посреди работы');
            });
            self::fail('Исключение должно долететь до вызывающего');
        } catch (RuntimeException $failure) {
            self::assertSame('сбой посреди работы', $failure->getMessage());
        }

        self::assertSame(0, $this->fetchInteger("SELECT COUNT(*) FROM users WHERE email = '" . $email . "'"));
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
}
