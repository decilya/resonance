<?php

declare(strict_types=1);

namespace App\Module\Message\Application;

/**
 * Результат запроса переписки: статус и сообщения (только при успехе).
 */
final class NegotiationFetchResult
{
    /**
     * @param NegotiationFetchStatus $status Итог запроса
     * @param list<NegotiationMessage> $messages Сообщения переписки; пусто, если запрос не удался
     * @param string $detail Пояснение к неудаче
     */
    private function __construct(
        public readonly NegotiationFetchStatus $status,
        public readonly array $messages,
        public readonly string $detail,
    ) {
    }

    /**
     * Успешный запрос.
     *
     * @param list<NegotiationMessage> $messages Сообщения переписки
     * @return self Результат «успех»
     */
    public static function ok(array $messages): self
    {
        return new self(NegotiationFetchStatus::Ok, $messages, '');
    }

    /**
     * Данные входа устарели.
     *
     * @return self Результат «нужен новый код»
     */
    public static function authExpired(): self
    {
        return new self(NegotiationFetchStatus::AuthExpired, [], 'Данные входа устарели');
    }

    /**
     * hh.ru показал проверку на робота.
     *
     * @return self Результат «капча»
     */
    public static function captcha(): self
    {
        return new self(NegotiationFetchStatus::Captcha, [], 'hh.ru показал проверку на робота');
    }

    /**
     * Временная неудача.
     *
     * @param string $detail Что случилось
     * @return self Результат «временная неудача»
     */
    public static function temporaryFailure(string $detail): self
    {
        return new self(NegotiationFetchStatus::TemporaryFailure, [], $detail);
    }
}
