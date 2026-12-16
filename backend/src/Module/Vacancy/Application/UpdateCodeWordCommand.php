<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Задание поправить кодовое слово вакансии вручную (TZ 8.3.4).
 */
final class UpdateCodeWordCommand
{
    /**
     * @param string $vacancyId UUID вакансии
     * @param string|null $codeWord Новое кодовое слово; null или пустая строка — убрать
     */
    public function __construct(
        public readonly string $vacancyId,
        public readonly ?string $codeWord,
    ) {
    }
}
