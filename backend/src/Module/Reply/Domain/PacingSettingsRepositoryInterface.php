<?php

declare(strict_types=1);

namespace App\Module\Reply\Domain;

/**
 * Хранилище настроек распределения откликов во времени.
 */
interface PacingSettingsRepositoryInterface
{
    /**
     * Читает настройки; без сохранённых — значения по умолчанию (30–180 секунд, ночная пауза включена).
     *
     * @param string $userId UUID владельца
     * @return PacingSettings Настройки распределения
     */
    public function get(string $userId): PacingSettings;

    /**
     * Сохраняет настройки, создавая запись при первом сохранении.
     *
     * @param string $userId UUID владельца
     * @param PacingSettings $settings Настройки распределения
     * @return void
     */
    public function save(string $userId, PacingSettings $settings): void;
}
