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

    /**
     * Из каких состояний отклик может перейти в это по ходу переписки.
     * Отказ не откатывается, приглашение не понижается до «пишут».
     *
     * @return list<self> Допустимые предыдущие состояния; пусто, если состояние не относится к переписке
     */
    public function conversationPredecessors(): array
    {
        return match ($this) {
            self::Writing => [self::Sent],
            self::Invitation => [self::Sent, self::Writing],
            self::Rejected => [self::Sent, self::Writing, self::Invitation],
            default => [],
        };
    }
}
