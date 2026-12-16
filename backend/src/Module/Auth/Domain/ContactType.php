<?php

declare(strict_types=1);

namespace App\Module\Auth\Domain;

/**
 * Чем владелец входит в hh.ru: телефон или почта (пароль не запрашивается никогда, TZ 8.1).
 * Значения совпадают с CHECK колонки hh_sessions.contact_type.
 */
enum ContactType: string
{
    case Phone = 'phone';
    case Email = 'email';
}
