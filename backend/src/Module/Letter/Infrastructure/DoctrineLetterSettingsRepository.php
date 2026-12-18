<?php

declare(strict_types=1);

namespace App\Module\Letter\Infrastructure;

use App\Module\Letter\Domain\LetterSettings;
use App\Module\Letter\Domain\LetterSettingsRepositoryInterface;
use App\Module\Letter\Domain\LetterTone;
use App\Shared\Infrastructure\Persistence\TypedRow;
use Doctrine\DBAL\Connection;

/**
 * Настройки писем в таблице user_settings: основное задание, указания, тон, контакты, модель.
 */
final class DoctrineLetterSettingsRepository implements LetterSettingsRepositoryInterface
{
    /** Модель для писем по умолчанию (совпадает со значением по умолчанию столбца llm_model). */
    private const string DEFAULT_MODEL = 'qwen2.5:14b-instruct-q4_K_M';

    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Читает настройки писем; без записи — значения по умолчанию.
     *
     * @param string $userId UUID владельца
     * @return LetterSettings Настройки писем
     */
    #[\Override]
    public function get(string $userId): LetterSettings
    {
        $row = $this->connection->fetchAssociative(
            'SELECT system_prompt, ai_instructions, letter_tone, letter_contacts, llm_model FROM user_settings WHERE user_id = :userId',
            ['userId' => $userId],
        );
        if ($row === false) {
            return new LetterSettings('', '', LetterTone::BusinessNatural, '', self::DEFAULT_MODEL);
        }
        $settingsRow = new TypedRow($row);

        return new LetterSettings(
            $settingsRow->string('system_prompt'),
            $settingsRow->string('ai_instructions'),
            LetterTone::from($settingsRow->string('letter_tone')),
            $settingsRow->string('letter_contacts'),
            $settingsRow->string('llm_model'),
        );
    }

    /**
     * Сохраняет настройки писем: создаёт запись или обновляет только столбцы писем.
     *
     * @param string $userId UUID владельца
     * @param LetterSettings $settings Настройки писем
     * @return void
     */
    #[\Override]
    public function save(string $userId, LetterSettings $settings): void
    {
        $this->connection->executeStatement(
            'INSERT INTO user_settings (user_id, system_prompt, ai_instructions, letter_tone, letter_contacts, llm_model)
             VALUES (:userId, :systemPrompt, :aiInstructions, :tone, :contacts, :model)
             ON CONFLICT (user_id) DO UPDATE SET
                 system_prompt = EXCLUDED.system_prompt,
                 ai_instructions = EXCLUDED.ai_instructions,
                 letter_tone = EXCLUDED.letter_tone,
                 letter_contacts = EXCLUDED.letter_contacts,
                 llm_model = EXCLUDED.llm_model,
                 updated_at = NOW()',
            [
                'userId' => $userId,
                'systemPrompt' => $settings->systemPrompt,
                'aiInstructions' => $settings->aiInstructions,
                'tone' => $settings->tone->value,
                'contacts' => $settings->contacts,
                'model' => $settings->model,
            ],
        );
    }
}
