<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Maintenance;

use Doctrine\DBAL\Connection;

/**
 * Очистка устаревших данных (TZ 9, «Очистка»): опубликованные исходящие события и записи журнала действий.
 */
final class RetentionRepository
{
    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Удаляет опубликованные исходящие события старше указанного числа дней.
     * Неотправленные и припаркованные строки не трогаются никогда.
     *
     * @param int $olderThanDays Возраст в днях (по умолчанию в ТЗ — 7)
     * @return int Сколько строк удалено
     */
    public function purgePublishedOutbox(int $olderThanDays): int
    {
        return (int) $this->connection->executeStatement(
            "DELETE FROM outbox_events WHERE published = TRUE AND created_at < NOW() - make_interval(days => :days)",
            ['days' => $olderThanDays],
        );
    }

    /**
     * Удаляет записи журнала действий старше указанного числа дней.
     *
     * @param int $olderThanDays Возраст в днях (по умолчанию в ТЗ — 90)
     * @return int Сколько строк удалено
     */
    public function purgeAgentLog(int $olderThanDays): int
    {
        return (int) $this->connection->executeStatement(
            "DELETE FROM agent_log WHERE created_at < NOW() - make_interval(days => :days) AND action <> 'letter_marked_bad'",
            ['days' => $olderThanDays],
        );
    }
}
