<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence;

use App\Shared\Domain\OwnerProviderInterface;
use Doctrine\DBAL\Connection;

/**
 * Единственный владелец из таблицы users: самый ранний пользователь; если таблица пуста, создаётся первый.
 */
final class DbalOwnerProvider implements OwnerProviderInterface
{
    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Возвращает владельца, создавая его при первом обращении.
     *
     * @return string UUID владельца
     */
    #[\Override]
    public function ownerId(): string
    {
        $existing = $this->connection->fetchAssociative('SELECT id FROM users ORDER BY created_at, id LIMIT 1');
        if ($existing !== false) {
            return (new TypedRow($existing))->string('id');
        }

        $created = $this->connection->fetchAssociative('INSERT INTO users DEFAULT VALUES RETURNING id');

        return (new TypedRow($created === false ? [] : $created))->string('id');
    }
}
