<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

use App\Module\Letter\Domain\LetterSettings;

/**
 * Задание сохранить настройки писем.
 */
final readonly class UpdateLetterSettingsCommand
{
    /**
     * @param string $userId UUID владельца
     * @param LetterSettings $settings Новые настройки писем
     */
    public function __construct(
        public string $userId,
        public LetterSettings $settings,
    ) {
    }
}
