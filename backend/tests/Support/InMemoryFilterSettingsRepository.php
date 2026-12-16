<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Filter\Domain\FilterSettings;
use App\Module\Filter\Domain\FilterSettingsRepositoryInterface;

/**
 * Хранилище настроек отбора в памяти: значения по умолчанию до первого сохранения.
 */
final class InMemoryFilterSettingsRepository implements FilterSettingsRepositoryInterface
{
    private FilterSettings $stored;

    /**
     * Задаёт «без ограничений, модель включена».
     */
    public function __construct()
    {
        $this->stored = new FilterSettings(null, true, [], [], [], [], [], true, '');
    }

    /**
     * Читает настройки.
     *
     * @param string $userId Владелец
     * @return FilterSettings Настройки
     */
    #[\Override]
    public function get(string $userId): FilterSettings
    {
        return $this->stored;
    }

    /**
     * Сохраняет настройки.
     *
     * @param string $userId Владелец
     * @param FilterSettings $settings Настройки
     * @return void
     */
    #[\Override]
    public function save(string $userId, FilterSettings $settings): void
    {
        $this->stored = $settings;
    }
}
