<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

use RuntimeException;

/**
 * Письмо не прошло проверку после всех попыток. Неудача постоянная:
 * сообщение уходит в очередь необработанных (TZ 8.6.5).
 */
final class LetterRejectedException extends RuntimeException
{
    /**
     * @param list<string> $violations Замечания последней проверки
     */
    public function __construct(public readonly array $violations)
    {
        parent::__construct('Письмо не прошло проверку: ' . implode('; ', $violations));
    }
}
