<?php

declare(strict_types=1);

namespace Tests\Integration\Module\Auth;

use App\Module\Auth\Application\RotateEncryptionKeyHandler;
use App\Module\Auth\Domain\EncryptedSessionBlob;
use App\Module\Auth\Domain\HhSession;
use App\Module\Auth\Infrastructure\DoctrineHhSessionRepository;
use App\Module\Auth\Infrastructure\LegacyCiphersProvider;
use App\Module\Auth\Infrastructure\SodiumSessionCipher;
use Symfony\Component\Uid\Uuid;
use Tests\Integration\IntegrationTestCase;

/**
 * Интеграционные тесты хранилища сессий hh.ru против настоящего PostgreSQL.
 *
 * Проверяют то, что unit-тесты с in-memory репозиторием не покрывают:
 * сохранение бинарных полей (BYTEA), обновление по id и работу ротации ключа через БД.
 */
final class DoctrineHhSessionRepositoryTest extends IntegrationTestCase
{
    private DoctrineHhSessionRepository $repository;

    /**
     * Создаёт репозиторий поверх настоящего менеджера сущностей.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new DoctrineHhSessionRepository($this->connection);
    }

    /**
     * Сохранённая сессия читается обратно с теми же байтами шифртекста и nonce.
     *
     * @return void
     */
    public function testSavedSessionRoundTripsBinaryFields(): void
    {
        $session = $this->createSession(keyVersion: 1);

        $this->repository->save($session);
        $stored = $this->repository->findAll();

        self::assertCount(1, $stored);
        self::assertSame($session->id, $stored[0]->id);
        self::assertSame($session->blob->ciphertext, $stored[0]->blob->ciphertext);
        self::assertSame($session->blob->nonce, $stored[0]->blob->nonce);
        self::assertSame('+79119947871', $stored[0]->contactValue);
    }

    /**
     * Повторное сохранение с тем же id обновляет запись, а не добавляет вторую,
     * и не считается «использованием» сессии: время последнего использования сохраняется.
     *
     * @return void
     */
    public function testSaveExistingUpdatesRowAndKeepsLastUsedAt(): void
    {
        $session = $this->createSession(keyVersion: 1);
        $this->repository->save($session);
        $this->connection->executeStatement(
            "UPDATE hh_sessions SET last_used_at = '2020-01-01 00:00:00+00' WHERE id = :id",
            ['id' => $session->id],
        );

        $cipher = new SodiumSessionCipher(base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)), 2);
        $this->repository->save($session->withBlob($cipher->encrypt('new-cookies')));

        self::assertSame(1, $this->fetchInteger('SELECT COUNT(*) FROM hh_sessions'));
        self::assertSame(2, $this->fetchInteger('SELECT key_version FROM hh_sessions'));
        self::assertStringStartsWith(
            '2020-01-01',
            $this->fetchText('SELECT last_used_at FROM hh_sessions'),
        );
    }

    /**
     * Ротация ключа через настоящую базу: после неё сессия расшифровывается новым ключом.
     *
     * @return void
     */
    public function testRotationReencryptsStoredSession(): void
    {
        $oldKey = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $newCipher = new SodiumSessionCipher(base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)), 2);
        $oldCipher = new SodiumSessionCipher($oldKey, 1);
        $this->repository->save($this->createSession(keyVersion: 1, blob: $oldCipher->encrypt('cookies-payload')));

        $rotation = new RotateEncryptionKeyHandler(
            $newCipher,
            $this->repository,
            new LegacyCiphersProvider(json_encode([1 => $oldKey], JSON_THROW_ON_ERROR)),
        );
        $rotatedCount = $rotation->rotateAll();

        self::assertSame(1, $rotatedCount);
        $stored = $this->repository->findAll()[0];
        self::assertSame(2, $stored->blob->keyVersion);
        self::assertSame('cookies-payload', $newCipher->decrypt($stored->blob));
    }

    /**
     * Поиск по владельцу, срок сессии и удаление: чужие сессии не затрагиваются.
     *
     * @return void
     */
    public function testFindByUserAndDeleteAreScopedToOwner(): void
    {
        $withExpiry = $this->createSession(keyVersion: 1, expiresAt: new \DateTimeImmutable('2027-01-15T00:00:00+00:00'));
        $other = $this->createSession(keyVersion: 1);
        $this->repository->save($withExpiry);
        $this->repository->save($other);

        $found = $this->repository->findByUserId($withExpiry->userId);
        self::assertNotNull($found);
        self::assertSame($withExpiry->id, $found->id);
        self::assertSame('2027-01-15T00:00:00+00:00', $found->expiresAt?->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM));
        self::assertNull($this->repository->findByUserId('018f0000-0000-7000-8000-0000000000ff'));

        $this->repository->deleteByUserId($withExpiry->userId);

        self::assertNull($this->repository->findByUserId($withExpiry->userId));
        self::assertNotNull($this->repository->findByUserId($other->userId));
    }

    /**
     * Собирает сессию нового пользователя с заданным блобом.
     *
     * @param int $keyVersion Версия ключа, если блоб не передан
     * @param EncryptedSessionBlob|null $blob Готовый блоб; по умолчанию шифруется случайным ключом
     * @param \DateTimeImmutable|null $expiresAt Срок сессии
     * @return HhSession Сессия, готовая к сохранению
     */
    private function createSession(int $keyVersion, ?EncryptedSessionBlob $blob = null, ?\DateTimeImmutable $expiresAt = null): HhSession
    {
        $cipher = new SodiumSessionCipher(base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)), $keyVersion);

        return new HhSession(
            Uuid::v7()->toRfc4122(),
            $this->insertUser(),
            $blob ?? $cipher->encrypt('cookies-payload'),
            'phone',
            '+79119947871',
            $expiresAt,
        );
    }
}
