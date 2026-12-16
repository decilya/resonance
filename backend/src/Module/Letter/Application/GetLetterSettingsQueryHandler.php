<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

use App\Module\Letter\Domain\LetterSettings;
use App\Module\Letter\Domain\LetterSettingsRepositoryInterface;

/**
 * Отдаёт настройки генерации писем владельца.
 */
final class GetLetterSettingsQueryHandler
{
    /**
     * @param LetterSettingsRepositoryInterface $settings Хранилище настроек писем
     */
    public function __construct(private readonly LetterSettingsRepositoryInterface $settings)
    {
    }

    /**
     * Читает настройки.
     *
     * @param GetLetterSettingsQuery $query Владелец
     * @return LetterSettings Настройки писем
     */
    public function getSettings(GetLetterSettingsQuery $query): LetterSettings
    {
        return $this->settings->get($query->userId);
    }
}
