<?php

declare(strict_types=1);

namespace App\Module\Message\Domain;

/**
 * Кто написал сообщение в переписке на hh.ru.
 */
enum MessageSender: string
{
    case Employer = 'employer';
    case Bot = 'bot';
    case System = 'system';

    /** Сам соискатель: такие сообщения не сохраняются (колонка from_type их не допускает). */
    case Applicant = 'applicant';
}
