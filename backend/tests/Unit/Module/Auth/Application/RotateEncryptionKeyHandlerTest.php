<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Auth\Application;

use App\Module\Auth\Application\RotateEncryptionKeyHandler;
use App\Module\Auth\Domain\EncryptedSessionBlob;
use App\Module\Auth\Domain\HhSession;
use App\Module\Auth\Domain\SessionCipherInterface;
use App\Module\Auth\Infrastructure\LegacyCiphersProvider;
use App\Module\Auth\Infrastructure\SodiumSessionCipher;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Module\Auth\InMemoryHhSessionRepository;

/**
 * Тесты для обработчика ротации ключа шифрования.
 *
 * Проверяет:
 * - Перешифровка всех сессий новым ключом с сохранением исходного текста
 * - Пропуск сессий с неизвестной версией ключа (например, если ротация уже была)
 *
 * Эти тесты пишутся ДО реализации класса (TDD Red-Green-Refactor).
 */
final class RotateEncryptionKeyHandlerTest extends TestCase
{
    /**
     * Проверяет, что обработчик перешифровывает все сессии новым ключом,
     * сохраняя исходный текст (cookies) и обновляя версию ключа.
     *
     * @return void
     */
    public function testReencryptsWithNewVersionAndPreservesPlaintext(): void
    {
        // Arrange: создаём старый и новый ключи, шифруем тестовые cookies старым ключом
        $oldKey = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $newKey = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));

        $oldCipher = new SodiumSessionCipher($oldKey, 1);
        $newCipher = new SodiumSessionCipher($newKey, 2);

        $plain = 'cookies-payload';
        $session = new HhSession(
            's1',
            'u1',
            $oldCipher->encrypt($plain),
            'phone',
            '+79119947871'
        );
        $repo = new InMemoryHhSessionRepository([$session]);

        // LegacyCiphersProvider читает старые ключи из JSON-карты {версия => ключ}
        $legacyProvider = new LegacyCiphersProvider(json_encode([1 => $oldKey], JSON_THROW_ON_ERROR));

        // Act: запускаем обработчик ротации
        $handler = new RotateEncryptionKeyHandler($newCipher, $repo, $legacyProvider);
        $rotated = $handler->rotateAll();

        // Assert: одна сессия перешифрована, версия ключа обновлена до 2, текст сохранён
        self::assertSame(1, $rotated);
        $stored = $repo->findAll()[0];
        self::assertSame(2, $stored->blob->keyVersion);
        self::assertSame($plain, $newCipher->decrypt($stored->blob));
    }

    /**
     * Проверяет, что сессии с неизвестной версией ключа пропускаются.
     * Это важно для идемпотентности: если ротация уже была, повторный запуск не должен ничего делать.
     *
     * @return void
     */
    public function testUnknownOldVersionSkipped(): void
    {
        // Arrange: сессия с версией ключа 99, которой нет в карте legacy-ключей
        $newKey = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $newCipher = new SodiumSessionCipher($newKey, 2);

        $session = new HhSession(
            's1',
            'u1',
            new EncryptedSessionBlob('x', str_repeat('n', 24), 99),
            'phone',
            '+79119947871'
        );
        $repo = new InMemoryHhSessionRepository([$session]);

        // Карта содержит только версию 1, версия 99 неизвестна
        $legacyProvider = new LegacyCiphersProvider(json_encode([1 => base64_encode(random_bytes(32))], JSON_THROW_ON_ERROR));

        // Act: запускаем обработчик
        $handler = new RotateEncryptionKeyHandler($newCipher, $repo, $legacyProvider);
        $rotated = $handler->rotateAll();

        // Assert: ноль сессий перешифровано (неизвестная версия пропущена)
        self::assertSame(0, $rotated);
    }
}
