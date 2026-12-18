<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Состояние одного источника языковой модели для показа владельцу.
 */
final class LlmProviderStatus
{
    /**
     * @param string $name Имя источника, например ollama или deepseek
     * @param bool $isPaid true, если источник платный (запасной путь под месячным ограничителем расходов)
     * @param bool $circuitOpen true, если предохранитель открыт: после серии отказов источник временно не используется
     */
    public function __construct(
        public readonly string $name,
        public readonly bool $isPaid,
        public readonly bool $circuitOpen,
    ) {
    }
}
