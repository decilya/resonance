<?php

declare(strict_types=1);

namespace App\Module\Filter\Domain;

/**
 * Хранилище настроек отбора владельца.
 */
interface FilterSettingsRepositoryInterface
{
    /**
     * Читает настройки отбора; если владелец ещё ничего не сохранял — настройки по умолчанию («без ограничений»).
     *
     * @param string $userId UUID владельца
     * @return FilterSettings Настройки отбора
     */
    public function get(string $userId): FilterSettings;

    /**
     * Сохраняет настройки отбора, создавая запись при первом сохранении.
     *
     * @param string $userId UUID владельца
     * @param FilterSettings $settings Настройки отбора
     * @return void
     */
    public function save(string $userId, FilterSettings $settings): void;
}
