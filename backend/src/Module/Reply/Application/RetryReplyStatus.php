<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Итог ручного повтора отклика.
 */
enum RetryReplyStatus
{
    /** Отклик возвращён в очередь, отправка запущена. */
    case Requeued;

    /** Повтор допустим только для откликов в состоянии «ошибка» или «предел». */
    case NotRetryable;
}
