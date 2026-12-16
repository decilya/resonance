<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Reply\Domain\PacingSettings;
use App\Module\Reply\Domain\PacingSettingsRepositoryInterface;

/**
 * Хранилище настроек распределения в памяти: 30–180 секунд и ночная пауза до первого сохранения.
 */
final class InMemoryPacingSettingsRepository implements PacingSettingsRepositoryInterface
{
    private PacingSettings $stored;

    /**
     * Задаёт значения по умолчанию.
     */
    public function __construct()
    {
        $this->stored = new PacingSettings(30, 180, true);
    }

    /**
     * Читает настройки.
     *
     * @param string $userId Владелец
     * @return PacingSettings Настройки
     */
    #[\Override]
    public function get(string $userId): PacingSettings
    {
        return $this->stored;
    }

    /**
     * Сохраняет настройки.
     *
     * @param string $userId Владелец
     * @param PacingSettings $settings Настройки
     * @return void
     */
    #[\Override]
    public function save(string $userId, PacingSettings $settings): void
    {
        $this->stored = $settings;
    }
}
