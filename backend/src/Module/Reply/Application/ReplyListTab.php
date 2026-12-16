<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Вкладка списка откликов: все, приглашения, «пишут», отказы.
 */
enum ReplyListTab: string
{
    case All = 'all';
    case Invitation = 'invitation';
    case Writing = 'writing';
    case Rejected = 'rejected';
}
