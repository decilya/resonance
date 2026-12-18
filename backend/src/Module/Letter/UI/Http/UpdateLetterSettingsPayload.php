<?php

declare(strict_types=1);

namespace App\Module\Letter\UI\Http;

use App\Module\Letter\Domain\LetterTone;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Тело запроса PUT /settings/letter. Ограничения — из TZ 6.4: задание до 8000 знаков,
 * указания до 2000, контакты до 300.
 */
final readonly class UpdateLetterSettingsPayload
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
        public string $systemPrompt,
        #[Assert\Length(max: 2000)]
        public string $aiInstructions,
        public LetterTone $tone,
        #[Assert\Length(max: 300)]
        public string $contacts,
        #[Assert\NotBlank]
        #[Assert\Length(max: 50)]
        public string $llmModel,
    ) {
    }
}
