<?php

declare(strict_types=1);

namespace App\Module\Auth\Infrastructure;

use App\Module\Auth\Domain\LegacyCiphersProviderInterface;
use App\Module\Auth\Domain\SessionCipherInterface;
use InvalidArgumentException;

/**
 * Строит шифраторы для прежних версий ключа из карты «версия => base64-ключ»,
 * заданной в окружении (HH_ENCRYPTION_LEGACY_KEYS_JSON).
 *
 * Конфигурация проверяется при каждом обращении, поэтому ошибка в env
 * всплывает сразу при запуске ротации, а не теряет сессии молча.
 */
final class LegacyCiphersProvider implements LegacyCiphersProviderInterface
{
    /**
     * @param string $keyByVersionJson JSON-объект вида {"1": "base64-ключ", "2": "base64-ключ"}
     */
    public function __construct(private readonly string $keyByVersionJson)
    {
    }

    /**
     * Разбирает карту ключей и создаёт шифратор для каждой версии.
     *
     * @return array<int, SessionCipherInterface> Шифраторы, индексированные номером версии ключа
     * @throws \JsonException Если конфигурация — невалидный JSON
     * @throws InvalidArgumentException Если JSON не объект или ключ не строка
     */
    #[\Override]
    public function all(): array
    {
        $keyByVersion = json_decode($this->keyByVersionJson, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($keyByVersion)) {
            throw new InvalidArgumentException('HH_ENCRYPTION_LEGACY_KEYS_JSON должен быть объектом версия=>ключ');
        }

        $ciphers = [];
        foreach ($keyByVersion as $version => $base64Key) {
            if (!is_string($base64Key)) {
                throw new InvalidArgumentException(sprintf('Ключ версии %s должен быть строкой base64', (string) $version));
            }
            $ciphers[(int) $version] = new SodiumSessionCipher($base64Key, (int) $version);
        }

        return $ciphers;
    }
}
