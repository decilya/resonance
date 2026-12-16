<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Letter\Domain\LetterSettings;
use App\Module\Letter\Domain\LetterSettingsRepositoryInterface;
use App\Module\Letter\Domain\LetterTone;

/**
 * Хранилище настроек писем в памяти: значения по умолчанию до первого сохранения.
 */
final class InMemoryLetterSettingsRepository implements LetterSettingsRepositoryInterface
{
    private LetterSettings $stored;

    /**
     * Задаёт заводские настройки.
     */
    public function __construct()
    {
        $this->stored = new LetterSettings('', '', LetterTone::BusinessNatural, '', 'qwen2.5:14b-instruct-q4_K_M');
    }

    /**
     * Читает настройки.
     *
     * @param string $userId Владелец
     * @return LetterSettings Настройки
     */
    #[\Override]
    public function get(string $userId): LetterSettings
    {
        return $this->stored;
    }

    /**
     * Сохраняет настройки.
     *
     * @param string $userId Владелец
     * @param LetterSettings $settings Настройки
     * @return void
     */
    #[\Override]
    public function save(string $userId, LetterSettings $settings): void
    {
        $this->stored = $settings;
    }
}
