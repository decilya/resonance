<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

use App\Module\Letter\Domain\LetterPrompt;
use App\Module\Letter\Domain\LetterSettings;
use App\Module\Letter\Domain\LetterSettingsRepositoryInterface;

/**
 * Сохраняет настройки писем. Текст основного задания, совпадающий с заводским, хранится пустым:
 * заводской текст остаётся единственным источником (docs/prompts/system-letter.md), и при его
 * обновлении у владельца, не менявшего задание, подхватывается новая версия.
 */
final class UpdateLetterSettingsHandler
{
    /**
     * @param LetterSettingsRepositoryInterface $settings Хранилище настроек писем
     */
    public function __construct(private readonly LetterSettingsRepositoryInterface $settings)
    {
    }

    /**
     * Нормализует и сохраняет настройки.
     *
     * @param UpdateLetterSettingsCommand $command Владелец и новые настройки
     * @return LetterSettings Сохранённые настройки
     */
    public function updateSettings(UpdateLetterSettingsCommand $command): LetterSettings
    {
        $incoming = $command->settings;
        $systemPrompt = trim($incoming->systemPrompt);

        $normalized = new LetterSettings(
            $systemPrompt === LetterPrompt::DEFAULT ? '' : $systemPrompt,
            trim($incoming->aiInstructions),
            $incoming->tone,
            trim($incoming->contacts),
            trim($incoming->model),
        );
        $this->settings->save($command->userId, $normalized);

        return $normalized;
    }
}
