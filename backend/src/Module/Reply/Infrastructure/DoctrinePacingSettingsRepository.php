<?php

declare(strict_types=1);

namespace App\Module\Reply\Infrastructure;

use App\Module\Reply\Domain\PacingSettings;
use App\Module\Reply\Domain\PacingSettingsRepositoryInterface;
use App\Shared\Infrastructure\Persistence\TypedRow;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Настройки распределения откликов в таблице user_settings: промежутки и ночная пауза.
 */
final class DoctrinePacingSettingsRepository implements PacingSettingsRepositoryInterface
{
    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Читает настройки; без записи — значения по умолчанию таблицы (30–180 секунд, ночная пауза включена).
     *
     * @param string $userId UUID владельца
     * @return PacingSettings Настройки распределения
     */
    #[\Override]
    public function get(string $userId): PacingSettings
    {
        $row = $this->connection->fetchAssociative(
            'SELECT pacing_min_sec, pacing_max_sec, night_pause_enabled FROM user_settings WHERE user_id = :userId',
            ['userId' => $userId],
        );
        if ($row === false) {
            return new PacingSettings(30, 180, true);
        }
        $settingsRow = new TypedRow($row);

        return new PacingSettings($settingsRow->int('pacing_min_sec'), $settingsRow->int('pacing_max_sec'), $settingsRow->bool('night_pause_enabled'));
    }

    /**
     * Сохраняет настройки: создаёт запись или обновляет столбцы распределения.
     *
     * @param string $userId UUID владельца
     * @param PacingSettings $settings Настройки распределения
     * @return void
     */
    #[\Override]
    public function save(string $userId, PacingSettings $settings): void
    {
        $this->connection->executeStatement(
            'INSERT INTO user_settings (user_id, pacing_min_sec, pacing_max_sec, night_pause_enabled)
             VALUES (:userId, :minGap, :maxGap, :nightPause)
             ON CONFLICT (user_id) DO UPDATE SET
                 pacing_min_sec = EXCLUDED.pacing_min_sec,
                 pacing_max_sec = EXCLUDED.pacing_max_sec,
                 night_pause_enabled = EXCLUDED.night_pause_enabled,
                 updated_at = NOW()',
            ['userId' => $userId, 'minGap' => $settings->minGapSeconds, 'maxGap' => $settings->maxGapSeconds, 'nightPause' => $settings->nightPauseEnabled],
            ['nightPause' => ParameterType::BOOLEAN],
        );
    }
}
