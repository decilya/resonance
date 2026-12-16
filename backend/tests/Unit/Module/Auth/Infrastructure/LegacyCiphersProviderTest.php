<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Auth\Infrastructure;

use App\Module\Auth\Infrastructure\LegacyCiphersProvider;
use InvalidArgumentException;
use JsonException;
use PHPUnit\Framework\TestCase;

/**
 * Тесты провайдера шифраторов для старых версий ключа.
 *
 * Проверяет, что карта «версия => ключ» из окружения превращается в шифраторы
 * с правильными версиями, а мусор в конфигурации ловится сразу, а не при ротации.
 */
final class LegacyCiphersProviderTest extends TestCase
{
    /**
     * Пустая карта (ротации ещё не было) даёт пустой список шифраторов.
     *
     * @return void
     */
    public function testEmptyMapGivesNoCiphers(): void
    {
        $provider = new LegacyCiphersProvider('{}');

        self::assertSame([], $provider->all());
    }

    /**
     * Каждая запись карты превращается в шифратор с версией из ключа карты.
     *
     * @return void
     */
    public function testBuildsCipherPerVersion(): void
    {
        $keyByVersion = [
            1 => base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)),
            3 => base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)),
        ];
        $provider = new LegacyCiphersProvider(json_encode($keyByVersion, JSON_THROW_ON_ERROR));

        $ciphers = $provider->all();

        self::assertSame([1, 3], array_keys($ciphers));
        self::assertSame(3, $ciphers[3]->keyVersion());
    }

    /**
     * Битый JSON в конфигурации приводит к исключению, а не к тихому пропуску ротации.
     *
     * @return void
     */
    public function testBrokenJsonRejected(): void
    {
        $this->expectException(JsonException::class);

        (new LegacyCiphersProvider('{not json'))->all();
    }

    /**
     * JSON, который не является объектом «версия => ключ», отвергается.
     *
     * @return void
     */
    public function testScalarJsonRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new LegacyCiphersProvider('"abc"'))->all();
    }

    /**
     * Значение ключа не строка — конфигурационная ошибка, а не повод для приведения типов.
     *
     * @return void
     */
    public function testNonStringKeyRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new LegacyCiphersProvider('{"1": 123}'))->all();
    }
}
