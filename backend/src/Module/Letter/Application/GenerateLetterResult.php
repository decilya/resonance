<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Итог генерации: созданный отклик и письмо, прошедшее проверку.
 */
final class GenerateLetterResult
{
    /**
     * @param string $replyId UUID отклика в состоянии «в очереди»
     * @param string $letterText Итоговый текст письма с контактами
     * @param int $attemptCount Сколько обращений к модели потребовалось (1–3)
     * @param string $providerName Источник, написавший принятое письмо
     */
    public function __construct(
        public readonly string $replyId,
        public readonly string $letterText,
        public readonly int $attemptCount,
        public readonly string $providerName,
    ) {
    }
}
