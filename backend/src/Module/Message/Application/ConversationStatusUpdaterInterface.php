<?php

declare(strict_types=1);

namespace App\Module\Message\Application;

use App\Module\Reply\Domain\ReplyStatus;

/**
 * Открытый интерфейс модуля откликов: сдвиг состояния отклика по ходу переписки.
 */
interface ConversationStatusUpdaterInterface
{
    /**
     * Переводит отклик в состояние переписки, если переход допустим (отказ не откатывается).
     *
     * @param string $replyId UUID отклика
     * @param ReplyStatus $status Целевое состояние: приглашение, отказ или «пишут»
     * @return void
     * @throws \InvalidArgumentException Если состояние не относится к переписке
     */
    public function moveTo(string $replyId, ReplyStatus $status): void;
}
