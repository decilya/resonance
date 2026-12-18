<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Задание поправить кодовое слово вакансии вручную (TZ 8.3.4).
 */
final readonly class UpdateCodeWordCommand
{
    /**
     * @param string $vacancyId UUID вакансии
     * @param string|null $codeWord Новое кодовое слово; null или пустая строка — убрать
     */
    public function __construct(
        public string $vacancyId,
        public ?string $codeWord,
    ) {
    }
}
