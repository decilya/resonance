<?php

declare(strict_types=1);

namespace App\Module\Message\Application;

/**
 * Открытый интерфейс модуля откликов для сообщений: за какими откликами следить (TZ 8.8.1).
 */
interface TrackedRepliesProviderInterface
{
    /**
     * Возвращает отправленные отклики с номером переписки на hh.ru.
     *
     * @return list<TrackedReply> Отклики для опроса, старые первыми
     */
    public function findRepliesToPoll(): array;
}
