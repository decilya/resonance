<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Logging;

/**
 * Убирает известные шаблоны секретов из текста: токен бота в адресе, заголовки авторизации,
 * параметры адреса и пароли в адресе. Применяется к сообщениям журнала и к тексту ошибок,
 * который уходит в заголовки Kafka. Секрет, вклеенный в произвольный текст, найти нельзя.
 */
final class TextScrubber
{
    /**
     * Шаблоны секретов внутри текста (сообщения исключений часто содержат адрес запроса с токеном).
     * Каждый шаблон заменяет только секретную часть.
     */
    private const array TEXT_SECRET_PATTERNS = [
        // Токен Telegram-бота в адресе: /bot123456:ABC-def/sendMessage
        '~/bot\d+:[A-Za-z0-9_-]+~' => '/bot***',
        // Заголовки и значения вида «Bearer xxx», «Basic xxx»
        '~\b(Bearer|Basic)\s+[A-Za-z0-9._\~+/=-]+~i' => '$1 ***',
        // Параметры адреса: ?token=..., &api_key=...
        '~([?&](?:access_token|token|api[_-]?key|key|secret|password|code)=)[^&\s]+~i' => '$1***',
        // Логин и пароль в адресе: https://user:pass@host
        '~://[^/\s:@]+:[^/\s@]+@~' => '://***@',
    ];

    /**
     * Убирает секреты из текста.
     *
     * @param string $text Исходный текст
     * @return string Текст с замаскированными секретами
     */
    public function scrub(string $text): string
    {
        foreach (self::TEXT_SECRET_PATTERNS as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return $text;
    }
}
