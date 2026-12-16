<?php

declare(strict_types=1);

namespace Tests\Integration\Shared;

use App\Module\Auth\Application\NoPendingLoginException;
use App\Module\Auth\Domain\ContactType;
use App\Module\Auth\Infrastructure\DoctrineRiskConsentRepository;
use App\Module\Auth\Infrastructure\RedisPendingLoginStore;
use App\Module\Auth\Infrastructure\SodiumSessionCipher;
use App\Shared\Infrastructure\Persistence\DbalOwnerProvider;
use App\Shared\Infrastructure\Redis\RedisConnectionFactory;
use Tests\Integration\IntegrationTestCase;

/**
 * Интеграционные тесты: единственный владелец в базе и хранение начатого входа в Redis.
 */
final class OwnerAndPendingLoginTest extends IntegrationTestCase
{
    /**
     * Владелец: если пользователей нет, создаётся один; дальше возвращается тот же.
     *
     * @return void
     */
    public function testOwnerIsCreatedOnceAndReused(): void
    {
        $this->connection->executeStatement('DELETE FROM users');
        $provider = new DbalOwnerProvider($this->connection);

        $firstId = $provider->ownerId();
        $secondId = $provider->ownerId();

        self::assertSame($firstId, $secondId);
        self::assertSame(1, $this->fetchInteger('SELECT COUNT(*) FROM users'));
    }

    /**
     * Начатый вход хранится зашифрованным: открытого состояния в Redis нет, а вспомнить его можно.
     *
     * @return void
     */
    public function testPendingLoginIsStoredEncryptedAndExpires(): void
    {
        $redisUrl = $_SERVER['REDIS_URL'] ?? null;
        self::assertIsString($redisUrl);
        $redis = (new RedisConnectionFactory())->connect($redisUrl);
        $cipher = new SodiumSessionCipher(base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)), 1);
        $store = new RedisPendingLoginStore($redis, $cipher);
        $userId = 'pending-' . bin2hex(random_bytes(4));

        $store->remember($userId, ContactType::Phone, '+79990000000', 'секретное-промежуточное-состояние');

        $rawStoredValue = $redis->get(RedisPendingLoginStore::KEY_PREFIX . $userId);
        self::assertIsString($rawStoredValue);
        self::assertStringNotContainsString('секретное', $rawStoredValue);
        self::assertGreaterThan(0, $redis->ttl(RedisPendingLoginStore::KEY_PREFIX . $userId));
        $pending = $store->recall($userId);
        self::assertSame('секретное-промежуточное-состояние', $pending->loginState);
        self::assertSame(ContactType::Phone, $pending->contactType);

        $store->forget($userId);
        $this->expectException(NoPendingLoginException::class);
        $store->recall($userId);
    }

    /**
     * Согласие с риском: по умолчанию не дано, после отметки сохраняется, момент не перезаписывается повтором.
     *
     * @return void
     */
    public function testRiskConsentIsStoredOnce(): void
    {
        $userId = $this->insertUser();
        $consents = new DoctrineRiskConsentRepository($this->connection);
        self::assertFalse($consents->hasConsent($userId));

        $consents->giveConsent($userId);
        $firstMoment = $this->fetchText("SELECT hh_risk_consent_at FROM user_settings WHERE user_id = '" . $userId . "'");
        $consents->giveConsent($userId);

        self::assertTrue($consents->hasConsent($userId));
        self::assertSame($firstMoment, $this->fetchText("SELECT hh_risk_consent_at FROM user_settings WHERE user_id = '" . $userId . "'"));
    }
}
