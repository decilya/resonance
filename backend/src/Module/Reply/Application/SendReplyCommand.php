<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

use App\Module\Reply\Domain\PacingSettings;

/**
 * Задание на отправку отклика (сообщение letter.generated или повтор).
 */
final class SendReplyCommand
{
    /**
     * @param string $replyId UUID отклика
     * @param PacingSettings $pacing Настройки распределения во времени владельца
     * @param int $attemptNumber Номер этой попытки отправки, от 1 (из заголовка сообщения повтора)
     */
    public function __construct(
        public readonly string $replyId,
        public readonly PacingSettings $pacing,
        public readonly int $attemptNumber = 1,
    ) {
    }
}
