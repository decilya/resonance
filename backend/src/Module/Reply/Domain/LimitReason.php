<?php

declare(strict_types=1);

namespace App\Module\Reply\Domain;

/**
 * Почему отклик ждёт освобождения предела. Значения совпадают с CHECK колонки replies.limit_reason.
 */
enum LimitReason: string
{
    /** Исчерпан наш суточный предел (скользящее окно 24 часа). */
    case DailyWindow = 'daily_window';

    /** hh.ru отказал по собственному пределу. */
    case HhLimit = 'hh_limit';
}
