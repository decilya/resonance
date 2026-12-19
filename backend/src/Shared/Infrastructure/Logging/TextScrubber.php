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
    /** Токен Telegram-бота в адресе: /bot123456:ABC-def/sendMessage. */
    private const string TELEGRAM_BOT_TOKEN = '~/bot\d+:[A-Za-z0-9_-]+~';

    /** Значение заголовка авторизации: «Bearer xxx», «Basic xxx». */
    private const string AUTH_HEADER = '~\b(?<scheme>Bearer|Basic)\s+[A-Za-z0-9._\~+/=-]+~i';

    /** Секретный параметр адреса: ?token=..., &api_key=.... */
    private const string URL_QUERY_SECRET = '~
        (?<name>[?&](?:access_token|token|api[_-]?key|key|secret|password|code)=)
        [^&\s]+
    ~xi';

    /** Логин и пароль в адресе: https://user:pass@host. */
    private const string URL_CREDENTIALS = '~://[^/\s:@]+:[^/\s@]+@~';

    /** Чем заменяется найденное: каждый шаблон меняет только секретную часть. */
    private const array MASKS = [
        self::TELEGRAM_BOT_TOKEN => '/bot***',
        self::AUTH_HEADER => '$1 ***',
        self::URL_QUERY_SECRET => '$1***',
        self::URL_CREDENTIALS => '://***@',
    ];

    /**
     * Убирает секреты из текста.
     *
     * @param string $text Исходный текст
     * @return string Текст с замаскированными секретами
     */
    public function scrub(string $text): string
    {
        foreach (self::MASKS as $pattern => $mask) {
            $text = preg_replace($pattern, $mask, $text) ?? $text;
        }

        return $text;
    }
}
