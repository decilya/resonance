<?php

declare(strict_types=1);

namespace App\Module\Auth\Infrastructure;

use App\Module\Auth\Domain\EncryptedSessionBlob;
use App\Module\Auth\Domain\HhSession;
use App\Module\Auth\Domain\HhSessionNotFoundException;
use App\Module\Auth\Domain\HhSessionRepositoryInterface;
use App\Shared\Infrastructure\Persistence\TypedRow;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Хранилище сессий hh.ru на PostgreSQL через DBAL — тот же стиль, что у остальных модулей (ADR-007).
 *
 * Превращает строки БД в доменные объекты и обратно, чтобы Domain не зависел от хранилища.
 * Время последнего использования при обновлении не трогается: ротация ключа не означает использование сессии.
 */
final class DoctrineHhSessionRepository implements HhSessionRepositoryInterface
{
    /** Столбцы сессии, которые читает репозиторий. */
    private const string COLUMNS = 'id, user_id, encrypted_cookies, nonce, key_version, contact_type, contact_value, expires_at';

    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Возвращает все сессии.
     *
     * @return list<HhSession> Сессии hh.ru всех пользователей
     */
    #[\Override]
    public function findAll(): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT ' . self::COLUMNS . ' FROM hh_sessions ORDER BY last_used_at, id');

        return array_map(fn (array $row): HhSession => $this->toDomain(new TypedRow($row)), $rows);
    }

    /**
     * Возвращает последнюю использованную сессию владельца.
     *
     * @param string $userId UUID владельца
     * @return HhSession Сессия владельца
     * @throws HhSessionNotFoundException Если у владельца нет сессии
     */
    #[\Override]
    public function getByUserId(string $userId): HhSession
    {
        return $this->findByUserId($userId)
            ?? throw new HhSessionNotFoundException(sprintf('У владельца %s нет подключённой сессии hh.ru', $userId));
    }

    /**
     * Ищет последнюю использованную сессию владельца.
     *
     * @param string $userId UUID владельца
     * @return HhSession|null Сессия либо null
     */
    #[\Override]
    public function findByUserId(string $userId): ?HhSession
    {
        $row = $this->connection->fetchAssociative(
            'SELECT ' . self::COLUMNS . ' FROM hh_sessions WHERE user_id = :userId ORDER BY last_used_at DESC, id LIMIT 1',
            ['userId' => $userId],
        );

        return $row === false ? null : $this->toDomain(new TypedRow($row));
    }

    /**
     * Удаляет все сессии владельца.
     *
     * @param string $userId UUID владельца
     * @return void
     */
    #[\Override]
    public function deleteByUserId(string $userId): void
    {
        $this->connection->executeStatement('DELETE FROM hh_sessions WHERE user_id = :userId', ['userId' => $userId]);
    }

    /**
     * Создаёт сессию или обновляет существующую по id.
     *
     * @param HhSession $session Сессия для сохранения
     * @return void
     */
    #[\Override]
    public function save(HhSession $session): void
    {
        $this->connection->executeStatement(
            'INSERT INTO hh_sessions (id, user_id, encrypted_cookies, nonce, key_version, contact_type, contact_value, expires_at)
             VALUES (:id, :userId, :ciphertext, :nonce, :keyVersion, :contactType, :contactValue, :expiresAt)
             ON CONFLICT (id) DO UPDATE SET
                 encrypted_cookies = EXCLUDED.encrypted_cookies,
                 nonce = EXCLUDED.nonce,
                 key_version = EXCLUDED.key_version,
                 contact_type = EXCLUDED.contact_type,
                 contact_value = EXCLUDED.contact_value,
                 expires_at = EXCLUDED.expires_at',
            [
                'id' => $session->id,
                'userId' => $session->userId,
                'ciphertext' => $session->blob->ciphertext,
                'nonce' => $session->blob->nonce,
                'keyVersion' => $session->blob->keyVersion,
                'contactType' => $session->contactType,
                'contactValue' => $session->contactValue,
                'expiresAt' => $session->expiresAt?->format('Y-m-d H:i:sP'),
            ],
            ['ciphertext' => ParameterType::LARGE_OBJECT, 'nonce' => ParameterType::LARGE_OBJECT],
        );
    }

    /**
     * Превращает строку БД в доменную сессию.
     *
     * @param TypedRow $row Строка таблицы hh_sessions
     * @return HhSession Доменная сессия
     */
    private function toDomain(TypedRow $row): HhSession
    {
        $expiresAt = $row->nullableString('expires_at');

        return new HhSession(
            $row->string('id'),
            $row->string('user_id'),
            new EncryptedSessionBlob($row->binary('encrypted_cookies'), $row->binary('nonce'), $row->int('key_version')),
            $row->string('contact_type'),
            $row->string('contact_value'),
            $expiresAt === null ? null : new DateTimeImmutable($expiresAt),
        );
    }
}
