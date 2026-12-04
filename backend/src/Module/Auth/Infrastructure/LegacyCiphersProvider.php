<?php

declare(strict_types=1);

namespace App\Module\Auth\Infrastructure;

use App\Module\Auth\Domain\SessionCipherInterface;
use InvalidArgumentException;

/**
 * Строит шифраторы для старых версий ключа из env-карты версия => base64-ключ.
 */
final class LegacyCiphersProvider
{
    private string $keyByVersionJson;

    public function __construct(string $keyByVersionJson)
    {
        $this->keyByVersionJson = $keyByVersionJson;
    }

    /** @return array<int, SessionCipherInterface> */
    public function all(): array
    {
        $map = json_decode($this->keyByVersionJson, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($map)) {
            throw new InvalidArgumentException('HH_ENCRYPTION_LEGACY_KEYS_JSON должен быть объектом версия=>ключ');
        }

        $ciphers = [];
        foreach ($map as $version => $key) {
            $version = (int) $version;
            $ciphers[$version] = new SodiumSessionCipher((string) $key, $version);
        }

        return $ciphers;
    }
}
