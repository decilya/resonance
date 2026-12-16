<?php

declare(strict_types=1);

namespace App\Module\Vacancy\UI\Http;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Тело запроса PUT /vacancies/{id}/code-word.
 */
final class CodeWordPayload
{
    /**
     * @param string|null $codeWord Кодовое слово (до 100 знаков); null или пустая строка — убрать слово
     */
    public function __construct(
        #[Assert\Length(max: 100)]
        public readonly ?string $codeWord,
    ) {
    }
}
