<?php

declare(strict_types=1);

namespace App\Module\Letter\Domain;

/**
 * Хранилище настроек генерации писем владельца.
 */
interface LetterSettingsRepositoryInterface
{
    /**
     * Читает настройки писем; без сохранённых — значения по умолчанию.
     *
     * @param string $userId UUID владельца
     * @return LetterSettings Настройки писем
     */
    public function get(string $userId): LetterSettings;

    /**
     * Сохраняет настройки писем, создавая запись при первом сохранении.
     *
     * @param string $userId UUID владельца
     * @param LetterSettings $settings Настройки писем
     * @return void
     */
    public function save(string $userId, LetterSettings $settings): void;
}
