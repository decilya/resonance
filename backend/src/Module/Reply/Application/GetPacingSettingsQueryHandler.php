<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

use App\Module\Reply\Domain\PacingSettings;
use App\Module\Reply\Domain\PacingSettingsRepositoryInterface;

/**
 * Отдаёт настройки распределения откликов во времени.
 */
final class GetPacingSettingsQueryHandler
{
    /**
     * @param PacingSettingsRepositoryInterface $settings Хранилище настроек
     */
    public function __construct(private readonly PacingSettingsRepositoryInterface $settings)
    {
    }

    /**
     * Читает настройки.
     *
     * @param GetPacingSettingsQuery $query Владелец
     * @return PacingSettings Настройки распределения
     */
    public function getSettings(GetPacingSettingsQuery $query): PacingSettings
    {
        return $this->settings->get($query->userId);
    }
}
