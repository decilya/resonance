<?php

declare(strict_types=1);

namespace App\Module\Reply\Domain;

/**
 * Состояние отклика. Набор значений совпадает с CHECK-ограничением колонки replies.status.
 */
enum ReplyStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Invitation = 'invitation';
    case Writing = 'writing';
    case Rejected = 'rejected';
    case Error = 'error';
    case Limit = 'limit';
    case Duplicate = 'duplicate';

    /**
     * Можно ли сейчас отправлять отклик: только в очереди или ожидающий освобождения предела.
     *
     * @return bool true, если отправка допустима
     */
    public function canBeSent(): bool
    {
        return $this === self::Queued || $this === self::Limit;
    }

    /**
     * Можно ли повторить отклик вручную (POST /replies/{id}/retry): только из «ошибка» и «предел».
     *
     * @return bool true, если ручной повтор допустим
     */
    public function canBeRetriedManually(): bool
    {
        return $this === self::Error || $this === self::Limit;
    }
}
