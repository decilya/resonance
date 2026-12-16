<?php

declare(strict_types=1);

namespace App\Module\Auth\Domain;

/**
 * Хранилище сессий hh.ru. Домен и приложение работают через него, не зная про Doctrine.
 */
interface HhSessionRepositoryInterface
{
    /**
     * Возвращает все сохранённые сессии.
     *
     * @return list<HhSession> Сессии hh.ru всех пользователей
     */
    public function findAll(): array;

    /**
     * Возвращает действующую сессию владельца (последнюю использованную).
     *
     * @param string $userId UUID владельца
     * @return HhSession Сессия владельца
     * @throws HhSessionNotFoundException Если у владельца нет подключённой сессии
     */
    public function getByUserId(string $userId): HhSession;

    /**
     * Ищет сессию владельца.
     *
     * @param string $userId UUID владельца
     * @return HhSession|null Сессия либо null, если владелец не подключён (осмысленное «нет»)
     */
    public function findByUserId(string $userId): ?HhSession;

    /**
     * Удаляет все сессии владельца (отключение и замена при повторном входе).
     *
     * @param string $userId UUID владельца
     * @return void
     */
    public function deleteByUserId(string $userId): void;

    /**
     * Сохраняет сессию: создаёт новую или обновляет существующую по id.
     *
     * @param HhSession $session Сессия для сохранения
     * @return void
     */
    public function save(HhSession $session): void;
}
