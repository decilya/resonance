<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

/**
 * Итог правки кодового слова.
 */
final class UpdateCodeWordResult
{
    /**
     * @param string|null $codeWord Сохранённое кодовое слово; null, если слово убрано
     */
    public function __construct(public readonly ?string $codeWord)
    {
    }
}
