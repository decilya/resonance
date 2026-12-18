<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

use App\Module\Reply\Domain\PacingSettings;

/**
 * Задание на отправку отклика (сообщение letter.generated или повтор).
 */
final readonly class SendReplyCommand
{
    /**
     * @param string $replyId UUID отклика
     * @param PacingSettings $pacing Настройки распределения во времени владельца
     * @param int $attemptNumber Номер этой попытки отправки, от 1 (из заголовка сообщения повтора)
     */
    public function __construct(
        public string $replyId,
        public PacingSettings $pacing,
        public int $attemptNumber = 1,
    ) {
    }
}
