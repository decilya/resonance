<?php

declare(strict_types=1);

namespace App\Module\Letter\Domain;

/**
 * Тон письма, который владелец выбирает в настройках (user_settings.letter_tone).
 */
enum LetterTone: string
{
    case BusinessNatural = 'business_natural';
    case Friendly = 'friendly';
    case Formal = 'formal';

    /**
     * Указание модели о тоне письма.
     *
     * @return string Фраза для задания модели
     */
    public function instruction(): string
    {
        return match ($this) {
            self::BusinessNatural => 'Тон письма: деловой, но живой и естественный, без канцелярита.',
            self::Friendly => 'Тон письма: дружелюбный и открытый, но без панибратства.',
            self::Formal => 'Тон письма: сдержанный и официальный, но без шаблонных формул.',
        };
    }
}
