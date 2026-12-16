<?php

declare(strict_types=1);

namespace App\Module\Filter\Application;

use App\Module\Filter\Domain\FilterSettings;

/**
 * Задание сохранить настройки отбора.
 */
final class UpdateFilterSettingsCommand
{
    /**
     * @param string $userId UUID владельца
     * @param FilterSettings $settings Новые настройки (как их прислал владелец)
     */
    public function __construct(
        public readonly string $userId,
        public readonly FilterSettings $settings,
    ) {
    }
}
