<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Auth;

use App\Module\Auth\Domain\HhSession;
use App\Module\Auth\Domain\HhSessionNotFoundException;
use App\Module\Auth\Domain\HhSessionRepositoryInterface;

/**
 * In-memory реализация репозитория сессий для unit-тестов.
 *
 * Хранит сессии в массиве по id, без базы данных, поэтому подходит
 * для быстрых тестов обработчиков.
 */
final class InMemoryHhSessionRepository implements HhSessionRepositoryInterface
{
    /** @var array<string, HhSession> Хранилище сессий: id => сессия */
    private array $sessionsById = [];

    /**
     * @param list<HhSession> $initialSessions Начальный набор сессий
     */
    public function __construct(array $initialSessions = [])
    {
        foreach ($initialSessions as $session) {
            $this->sessionsById[$session->id] = $session;
        }
    }

    /**
     * Возвращает все сессии списком.
     *
     * @return list<HhSession> Все сохранённые сессии
     */
    #[\Override]
    public function findAll(): array
    {
        return array_values($this->sessionsById);
    }

    /**
     * Возвращает сессию владельца.
     *
     * @param string $userId UUID владельца
     * @return HhSession Сессия владельца
     * @throws HhSessionNotFoundException Если у владельца нет сессии
     */
    #[\Override]
    public function getByUserId(string $userId): HhSession
    {
        return $this->findByUserId($userId) ?? throw new HhSessionNotFoundException('Сессия не найдена');
    }

    /**
     * Ищет сессию владельца.
     *
     * @param string $userId UUID владельца
     * @return HhSession|null Сессия либо null
     */
    #[\Override]
    public function findByUserId(string $userId): ?HhSession
    {
        foreach ($this->sessionsById as $session) {
            if ($session->userId === $userId) {
                return $session;
            }
        }

        return null;
    }

    /**
     * Удаляет сессии владельца.
     *
     * @param string $userId UUID владельца
     * @return void
     */
    #[\Override]
    public function deleteByUserId(string $userId): void
    {
        $this->sessionsById = array_filter($this->sessionsById, static fn (HhSession $session): bool => $session->userId !== $userId);
    }

    /**
     * Сохраняет сессию (создание или обновление по id).
     *
     * @param HhSession $session Сессия для сохранения
     * @return void
     */
    #[\Override]
    public function save(HhSession $session): void
    {
        $this->sessionsById[$session->id] = $session;
    }
}
