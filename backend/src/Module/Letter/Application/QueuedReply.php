<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Итог постановки отклика в очередь: номер отклика и был ли он создан сейчас.
 */
final class QueuedReply
{
    /**
     * @param string $replyId UUID отклика
     * @param bool $wasCreated true, если отклик создан этим вызовом; false, если для пары «владелец и вакансия» он уже был
     */
    public function __construct(
        public readonly string $replyId,
        public readonly bool $wasCreated,
    ) {
    }
}
