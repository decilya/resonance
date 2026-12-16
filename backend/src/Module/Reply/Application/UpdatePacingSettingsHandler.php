<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

use App\Module\Reply\Domain\PacingSettings;
use App\Module\Reply\Domain\PacingSettingsRepositoryInterface;

/**
 * Сохраняет настройки распределения откликов во времени.
 */
final class UpdatePacingSettingsHandler
{
    /**
     * @param PacingSettingsRepositoryInterface $settings Хранилище настроек
     */
    public function __construct(private readonly PacingSettingsRepositoryInterface $settings)
    {
    }

    /**
     * Сохраняет настройки.
     *
     * @param UpdatePacingSettingsCommand $command Владелец и новые настройки
     * @return PacingSettings Сохранённые настройки
     */
    public function updateSettings(UpdatePacingSettingsCommand $command): PacingSettings
    {
        $this->settings->save($command->userId, $command->settings);

        return $command->settings;
    }
}
