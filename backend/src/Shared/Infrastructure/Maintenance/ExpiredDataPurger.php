<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Maintenance;

/**
 * Ежедневная очистка: опубликованные исходящие события старше 7 дней и журнал действий старше 90 дней.
 * Набор эталонов писем (letter_reference_samples) очисткой не затрагивается. Срок хранения задан здесь один раз:
 * им пользуются и ручная команда, и планировщик.
 */
final class ExpiredDataPurger
{
    /** Сколько дней хранятся опубликованные исходящие события. */
    private const int OUTBOX_RETENTION_DAYS = 7;

    /** Сколько дней хранится журнал действий. */
    private const int AGENT_LOG_RETENTION_DAYS = 90;

    /**
     * @param RetentionRepository $retention Удаление в базе
     */
    public function __construct(private readonly RetentionRepository $retention)
    {
    }

    /**
     * Удаляет устаревшие данные.
     *
     * @return PurgeReport Сколько строк удалено
     */
    public function purge(): PurgeReport
    {
        return new PurgeReport(
            $this->retention->purgePublishedOutbox(self::OUTBOX_RETENTION_DAYS),
            $this->retention->purgeAgentLog(self::AGENT_LOG_RETENTION_DAYS),
        );
    }
}
