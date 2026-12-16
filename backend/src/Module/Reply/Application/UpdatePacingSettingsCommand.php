<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

use App\Module\Reply\Domain\PacingSettings;

/**
 * Задание сохранить настройки распределения откликов во времени.
 */
final class UpdatePacingSettingsCommand
{
    /**
     * @param string $userId UUID владельца
     * @param PacingSettings $settings Новые настройки (границы уже проверены самим объектом)
     */
    public function __construct(
        public readonly string $userId,
        public readonly PacingSettings $settings,
    ) {
    }
}
