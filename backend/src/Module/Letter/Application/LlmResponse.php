<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Ответ языковой модели: текст, число потраченных токенов и кто ответил.
 */
final class LlmResponse
{
    /**
     * @param string $text Текст ответа модели
     * @param int $tokensUsed Сколько токенов израсходовано (для журнала и учёта расходов)
     * @param string $providerName Имя источника, давшего ответ
     */
    public function __construct(
        public readonly string $text,
        public readonly int $tokensUsed,
        public readonly string $providerName,
    ) {
    }
}
