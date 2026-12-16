<?php

declare(strict_types=1);

namespace App\Module\Letter\Domain;

/**
 * Итог проверки письма: текст после нормализации и список замечаний.
 */
final class LetterValidation
{
    /**
     * @param string $text Письмо с заменёнными тире (его и сохраняем)
     * @param list<string> $violations Замечания; пусто, если письмо годится
     */
    public function __construct(
        public readonly string $text,
        public readonly array $violations,
    ) {
    }

    /**
     * Годится ли письмо.
     *
     * @return bool true, если замечаний нет
     */
    public function isValid(): bool
    {
        return $this->violations === [];
    }
}
