<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Auth\Infrastructure;

use App\Module\Auth\Domain\HhSession;
use App\Module\Auth\Domain\HhSessionNotFoundException;
use App\Module\Auth\Infrastructure\DecryptingHhSessionStateProvider;
use App\Module\Auth\Infrastructure\LegacyCiphersProvider;
use App\Module\Auth\Infrastructure\SessionDecryptionFailedException;
use App\Module\Auth\Infrastructure\SodiumSessionCipher;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Module\Auth\InMemoryHhSessionRepository;

/**
 * Тесты выдачи расшифрованного состояния браузера модулю откликов:
 * подходит и текущий ключ, и прежний (до ротации).
 */
final class DecryptingHhSessionStateProviderTest extends TestCase
{
    /**
     * Сессия на текущем ключе расшифровывается текущим шифратором.
     *
     * @return void
     */
    public function testDecryptsWithCurrentKey(): void
    {
        $currentKey = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $currentCipher = new SodiumSessionCipher($currentKey, 2);
        $repository = new InMemoryHhSessionRepository([$this->session('u1', $currentCipher->encrypt('{"cookies":["a"]}'))]);

        $provider = new DecryptingHhSessionStateProvider($repository, $currentCipher, new LegacyCiphersProvider('{}'));

        self::assertSame('{"cookies":["a"]}', $provider->storageStateFor('u1'));
    }

    /**
     * Сессия, ещё не перешифрованная после смены ключа, расшифровывается прежним ключом.
     *
     * @return void
     */
    public function testDecryptsWithLegacyKeyBeforeRotation(): void
    {
        $oldKey = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $oldCipher = new SodiumSessionCipher($oldKey, 1);
        $currentCipher = new SodiumSessionCipher(base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)), 2);
        $repository = new InMemoryHhSessionRepository([$this->session('u1', $oldCipher->encrypt('state'))]);

        $provider = new DecryptingHhSessionStateProvider($repository, $currentCipher, new LegacyCiphersProvider(json_encode([1 => $oldKey], JSON_THROW_ON_ERROR)));

        self::assertSame('state', $provider->storageStateFor('u1'));
    }

    /**
     * Ключа нужной версии нет — понятное исключение, а не молчаливый сбой.
     *
     * @return void
     */
    public function testUnknownKeyVersionThrows(): void
    {
        $lostCipher = new SodiumSessionCipher(base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)), 1);
        $currentCipher = new SodiumSessionCipher(base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)), 2);
        $repository = new InMemoryHhSessionRepository([$this->session('u1', $lostCipher->encrypt('state'))]);

        $this->expectException(SessionDecryptionFailedException::class);

        (new DecryptingHhSessionStateProvider($repository, $currentCipher, new LegacyCiphersProvider('{}')))->storageStateFor('u1');
    }

    /**
     * У владельца нет сессии — исключение «не подключено».
     *
     * @return void
     */
    public function testMissingSessionThrows(): void
    {
        $currentCipher = new SodiumSessionCipher(base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)), 1);

        $this->expectException(HhSessionNotFoundException::class);

        (new DecryptingHhSessionStateProvider(new InMemoryHhSessionRepository(), $currentCipher, new LegacyCiphersProvider('{}')))->storageStateFor('u-none');
    }

    /**
     * Собирает сессию владельца с заданным блобом.
     *
     * @param string $userId Владелец
     * @param \App\Module\Auth\Domain\EncryptedSessionBlob $blob Зашифрованные данные
     * @return HhSession Сессия
     */
    private function session(string $userId, \App\Module\Auth\Domain\EncryptedSessionBlob $blob): HhSession
    {
        return new HhSession('s-' . $userId, $userId, $blob, 'phone', '+79000000000');
    }
}
