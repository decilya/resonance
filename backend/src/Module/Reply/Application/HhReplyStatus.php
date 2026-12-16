<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Исход попытки отправить отклик на hh.ru.
 */
enum HhReplyStatus
{
    /** Отклик отправлен. */
    case Sent;

    /** На эту вакансию уже откликались. */
    case Duplicate;

    /** hh.ru отказал из-за своего суточного предела. */
    case LimitReached;

    /** hh.ru показал проверку на робота. */
    case Captcha;

    /** Данные входа устарели, нужен новый код. */
    case AuthExpired;

    /** Временная неудача: сеть, таймаут, ошибка на стороне hh.ru или процесса. */
    case TemporaryFailure;
}
