<?php

declare(strict_types=1);

namespace App\Module\Auth\Domain;

/**
 * Хранилище сессий hh.ru.
 */
interface HhSessionRepositoryInterface
{
    /** @return list<HhSession> */
    public function findAll(): array;

    public function save(HhSession $session): void;
}
