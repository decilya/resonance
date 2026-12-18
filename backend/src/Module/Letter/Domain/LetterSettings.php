<?php

declare(strict_types=1);

namespace App\Module\Letter\Domain;

/**
 * Настройки генерации писем владельца.
 */
final readonly class LetterSettings
{
    /**
     * @param string $systemPrompt Основное задание модели; пустое — применяется заводское (LetterPrompt::DEFAULT)
     * @param string $aiInstructions Дополнительные указания владельца
     * @param LetterTone $tone Тон письма
     * @param string $contacts Контакты: дописываются к письму дословно, модели не передаются
     * @param string $model Модель для генерации, например qwen2.5:14b-instruct-q4_K_M
     */
    public function __construct(
        public string $systemPrompt,
        public string $aiInstructions,
        public LetterTone $tone,
        public string $contacts,
        public string $model,
    ) {
    }
}
