<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Auth;

use App\Module\Auth\Domain\HhSession;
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
    public function findAll(): array
    {
        return array_values($this->sessionsById);
    }

    /**
     * Сохраняет сессию (создание или обновление по id).
     *
     * @param HhSession $session Сессия для сохранения
     * @return void
     */
    public function save(HhSession $session): void
    {
        $this->sessionsById[$session->id] = $session;
    }
}
