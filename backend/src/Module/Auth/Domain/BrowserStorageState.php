<?php

declare(strict_types=1);

namespace App\Module\Auth\Domain;

use InvalidArgumentException;
use JsonException;

/**
 * Состояние браузера (cookies) для входа на hh.ru, вставленное владельцем вручную (TZ 8.2).
 *
 * Проверяется форма: JSON-объект с непустым списком cookies, у каждого есть имя,
 * и среди них есть хотя бы один cookie домена hh.ru. Это отсекает мусор до шифрования
 * и обращения к hh.ru. Неизменяемый объект-значение.
 */
final class BrowserStorageState
{
    /** Домен hh.ru, cookie которого подтверждает, что вставлено именно оно. */
    private const string HH_DOMAIN_SUFFIX = 'hh.ru';

    /**
     * @param string $json Проверенное состояние браузера в виде JSON
     */
    private function __construct(public readonly string $json)
    {
    }

    /**
     * Разбирает и проверяет вставленные данные.
     *
     * @param string $json Вставленный владельцем JSON состояния браузера
     * @return self Проверенное состояние
     * @throws InvalidArgumentException Если данные не JSON-объект нужной формы
     */
    public static function fromJson(string $json): self
    {
        try {
            $decodedState = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('Данные браузера не являются корректным JSON');
        }
        if (!is_array($decodedState) || !isset($decodedState['cookies']) || !is_array($decodedState['cookies']) || $decodedState['cookies'] === []) {
            throw new InvalidArgumentException('В данных браузера нет списка cookies');
        }

        $hasHhCookie = false;
        foreach ($decodedState['cookies'] as $cookie) {
            if (!is_array($cookie) || !is_string($cookie['name'] ?? null) || $cookie['name'] === '') {
                throw new InvalidArgumentException('У каждого cookie должно быть имя');
            }
            $domain = $cookie['domain'] ?? null;
            if (is_string($domain) && str_ends_with(ltrim($domain, '.'), self::HH_DOMAIN_SUFFIX)) {
                $hasHhCookie = true;
            }
        }
        if (!$hasHhCookie) {
            throw new InvalidArgumentException('Среди cookies нет ни одного cookie hh.ru');
        }

        return new self($json);
    }
}
