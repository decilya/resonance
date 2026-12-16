<?php

declare(strict_types=1);

namespace App\Module\Letter\UI\Http;

use App\Module\Letter\Domain\LetterTone;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Тело запроса PUT /settings/letter. Ограничения — из TZ 6.4: задание до 8000 знаков,
 * указания до 2000, контакты до 300.
 */
final class UpdateLetterSettingsPayload
{
    /**
     * @param string $systemPrompt Основное задание модели; пустое — заводской текст
     * @param string $aiInstructions Дополнительные указания
     * @param LetterTone $tone Тон письма
     * @param string $contacts Контакты: дописываются к письму, модели не передаются
     * @param string $llmModel Модель для писем
     */
    public function __construct(
        #[Assert\Length(max: 8000)]
        public readonly string $systemPrompt,
        #[Assert\Length(max: 2000)]
        public readonly string $aiInstructions,
        public readonly LetterTone $tone,
        #[Assert\Length(max: 300)]
        public readonly string $contacts,
        #[Assert\NotBlank]
        #[Assert\Length(max: 50)]
        public readonly string $llmModel,
    ) {
    }
}
