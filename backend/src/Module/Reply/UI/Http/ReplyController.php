<?php

declare(strict_types=1);

namespace App\Module\Reply\UI\Http;

use App\Module\Reply\Application\ListRepliesQuery;
use App\Module\Reply\Application\ListRepliesQueryHandler;
use App\Module\Reply\Application\ListReplyMessagesQuery;
use App\Module\Reply\Application\ListReplyMessagesQueryHandler;
use App\Module\Reply\Application\MarkBadLetterCommand;
use App\Module\Reply\Application\MarkBadLetterHandler;
use App\Module\Reply\Application\RetryReplyCommand;
use App\Module\Reply\Application\RetryReplyHandler;
use App\Module\Reply\Application\RetryReplyStatus;
use App\Shared\Domain\OwnerProviderInterface;
use App\Shared\UI\Http\ApiErrorResponse;
use DateTimeInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * Отклики (TZ 10, «Отклики»): список, переписка, ручной повтор, пометка плохого письма.
 */
final class ReplyController
{
    /**
     * @param OwnerProviderInterface $owner Владелец системы
     * @param ListRepliesQueryHandler $listHandler Список
     * @param ListReplyMessagesQueryHandler $messagesHandler Переписка
     * @param RetryReplyHandler $retryHandler Ручной повтор
     * @param MarkBadLetterHandler $badLetterHandler Пометка плохого письма
     */
    public function __construct(
        private readonly OwnerProviderInterface $owner,
        private readonly ListRepliesQueryHandler $listHandler,
        private readonly ListReplyMessagesQueryHandler $messagesHandler,
        private readonly RetryReplyHandler $retryHandler,
        private readonly MarkBadLetterHandler $badLetterHandler,
    ) {
    }

    /**
     * GET /replies?tab=...&page=1&perPage=20 — список откликов.
     *
     * @param ReplyListParams $params Вкладка и страница
     * @return JsonResponse (items, page, perPage, total, totalPages)
     */
    #[Route('/api/v1/replies', name: 'api_replies_list', methods: ['GET'])]
    public function list(#[MapQueryString] ReplyListParams $params = new ReplyListParams()): JsonResponse
    {
        $repliesPage = $this->listHandler->listReplies(new ListRepliesQuery($this->owner->ownerId(), $params->tab, $params->page, $params->perPage));

        return new JsonResponse([
            'items' => array_map(static fn ($replyItem): array => [
                'id' => $replyItem->id,
                'vacancyTitle' => $replyItem->vacancyTitle,
                'companyName' => $replyItem->companyName,
                'salaryFrom' => $replyItem->salaryFrom,
                'salaryTo' => $replyItem->salaryTo,
                'status' => $replyItem->status->value,
                'sentAt' => $replyItem->sentAt?->format(DateTimeInterface::ATOM),
            ], $repliesPage->items),
            'page' => $repliesPage->page,
            'perPage' => $repliesPage->perPage,
            'total' => $repliesPage->total,
            'totalPages' => $repliesPage->totalPages,
        ]);
    }

    /**
     * GET /replies/{id}/messages — переписка по отклику.
     *
     * @param string $id UUID отклика
     * @return JsonResponse (messages)
     */
    #[Route('/api/v1/replies/{id}/messages', name: 'api_replies_messages', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function messages(string $id): JsonResponse
    {
        $conversation = $this->messagesHandler->listMessages(new ListReplyMessagesQuery($this->owner->ownerId(), $id));

        return new JsonResponse(['messages' => array_map(static fn ($message): array => [
            'id' => $message->id,
            'fromType' => $message->fromType,
            'text' => $message->text,
            'messageType' => $message->messageType,
            'receivedAt' => $message->receivedAt->format(DateTimeInterface::ATOM),
        ], $conversation->messages)]);
    }

    /**
     * POST /replies/{id}/retry — повторяет отклик в состоянии «ошибка» или «предел».
     *
     * @param string $id UUID отклика
     * @return JsonResponse (status: "requeued") либо 409 reply_not_retryable
     */
    #[Route('/api/v1/replies/{id}/retry', name: 'api_replies_retry', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function retry(string $id): JsonResponse
    {
        $retryOutcome = $this->retryHandler->retryReply(new RetryReplyCommand($this->owner->ownerId(), $id));

        return match ($retryOutcome->status) {
            RetryReplyStatus::Requeued => new JsonResponse(['status' => 'requeued']),
            RetryReplyStatus::NotRetryable => ApiErrorResponse::create(409, 'reply_not_retryable', 'Повторить можно только отклик в состоянии «ошибка» или «предел»'),
        };
    }

    /**
     * POST /replies/{id}/mark-bad-letter — помечает письмо плохим для набора эталонов.
     *
     * @param string $id UUID отклика
     * @return JsonResponse (status: "marked")
     */
    #[Route('/api/v1/replies/{id}/mark-bad-letter', name: 'api_replies_mark_bad_letter', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function markBadLetter(string $id): JsonResponse
    {
        $this->badLetterHandler->markBadLetter(new MarkBadLetterCommand($this->owner->ownerId(), $id));

        return new JsonResponse(['status' => 'marked']);
    }
}
