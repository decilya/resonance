<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Message\Application\ConversationStatusUpdaterInterface;
use App\Module\Message\Application\TrackedReply;
use App\Module\Message\Application\TrackedRepliesProviderInterface;
use App\Module\Reply\Domain\ReplyStatus;

/**
 * Отклики под наблюдением и обновление их состояний для тестов.
 */
final class FakeConversationReplies implements TrackedRepliesProviderInterface, ConversationStatusUpdaterInterface
{
    /** @var array<string, ReplyStatus> Назначенные состояния по номеру отклика */
    public array $assignedStatuses = [];

    /**
     * @param list<TrackedReply> $trackedReplies Отклики, за которыми следим
     */
    public function __construct(private readonly array $trackedReplies)
    {
    }

    /**
     * Отдаёт отклики под наблюдением.
     *
     * @return list<TrackedReply> Отклики
     */
    #[\Override]
    public function findRepliesToPoll(): array
    {
        return $this->trackedReplies;
    }

    /**
     * Запоминает назначенное состояние.
     *
     * @param string $replyId Номер отклика
     * @param ReplyStatus $status Новое состояние
     * @return void
     */
    #[\Override]
    public function moveTo(string $replyId, ReplyStatus $status): void
    {
        $this->assignedStatuses[$replyId] = $status;
    }
}
