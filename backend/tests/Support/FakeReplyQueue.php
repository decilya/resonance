<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Letter\Application\ReplyQueueInterface;

/**
 * Очередь откликов для тестов: запоминает поставленные отклики и выдаёт предсказуемые номера.
 */
final class FakeReplyQueue implements ReplyQueueInterface
{
    /** @var list<array{userId: string, resumeId: string, vacancyId: string, letterText: string}> */
    public array $queuedReplies = [];

    /**
     * Запоминает отклик.
     *
     * @param string $userId UUID владельца
     * @param string $resumeId UUID резюме
     * @param string $vacancyId UUID вакансии
     * @param string $letterText Итоговый текст письма
     * @return string Номер отклика
     */
    public function enqueue(string $userId, string $resumeId, string $vacancyId, string $letterText): string
    {
        $this->queuedReplies[] = ['userId' => $userId, 'resumeId' => $resumeId, 'vacancyId' => $vacancyId, 'letterText' => $letterText];

        return 'reply-' . count($this->queuedReplies);
    }
}
