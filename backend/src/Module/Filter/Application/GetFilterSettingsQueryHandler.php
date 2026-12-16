<?php

declare(strict_types=1);

namespace App\Module\Filter\Application;

use App\Module\Filter\Domain\FilterSettings;
use App\Module\Filter\Domain\FilterSettingsRepositoryInterface;

/**
 * Отдаёт настройки отбора владельца.
 */
final class GetFilterSettingsQueryHandler
{
    /**
     * @param FilterSettingsRepositoryInterface $settings Хранилище настроек
     */
    public function __construct(private readonly FilterSettingsRepositoryInterface $settings)
    {
    }

    /**
     * Читает настройки.
     *
     * @param GetFilterSettingsQuery $query Владелец
     * @return FilterSettings Настройки отбора
     */
    public function getSettings(GetFilterSettingsQuery $query): FilterSettings
    {
        return $this->settings->get($query->userId);
    }
}
