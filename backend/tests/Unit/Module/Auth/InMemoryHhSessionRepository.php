<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Auth;

use App\Module\Auth\Domain\HhSession;
use App\Module\Auth\Domain\HhSessionRepositoryInterface;

/**
 * In-memory реализация репозитория сессий для unit-тестов.
 *
 * Хранит сессии в ассоциативном массиве по ID. Не требует базы данных,
 * поэтому подходит для быстрых unit-тестов обработчиков.
 *
 * Используется в тестах RotateEncryptionKeyHandler и других,
 * где нужна изоляция от инфраструктуры.
 */
final class InMemoryHhSessionRepository implements HhSessionRepositoryInterface
{
    /** @var array<string, HhSession> Хранилище сессий: ID => сессия */
    private array $items = [];

    /**
     * Конструктор: инициализирует хранилище переданными сессиями.
     *
     * @param list<HhSession> $items Начальный набор сессий (по умолчанию пустой)
     */
    public function __construct(array $items = [])
    {
        foreach ($items as $item) {
            $this->items[$item->id] = $item;
        }
    }

    /**
     * Возвращает все сессии в виде нумерованного списка.
     *
     * @return list<HhSession> Список всех сессий
     */
    public function findAll(): array
    {
        return array_values($this->items);
    }

    /**
     * Сохраняет сессию в хранилище (создание или обновление по ID).
     *
     * @param HhSession $session Сессия для сохранения
     * @return void
     */
    public function save(HhSession $session): void
    {
        $this->items[$session->id] = $session;
    }
}
