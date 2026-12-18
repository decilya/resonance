<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Ollama;

/**
 * Ответ Ollama на запрос чата.
 */
final readonly class OllamaReply
{
    /**
     * @param string $content Текст ответа модели
     * @param int $tokensUsed Сколько токенов израсходовано (вопрос и ответ); 0, если Ollama не сообщила
     */
    public function __construct(
        public string $content,
        public int $tokensUsed,
    ) {
    }
}
