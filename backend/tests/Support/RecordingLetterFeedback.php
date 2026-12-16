<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Reply\Domain\LetterFeedbackRepositoryInterface;

/**
 * Пометки плохих писем для тестов: запоминает записанное.
 */
final class RecordingLetterFeedback implements LetterFeedbackRepositoryInterface
{
    /** @var list<array{userId: string, replyId: string, letterText: string}> */
    public array $badLetters = [];

    /**
     * Запоминает пометку.
     *
     * @param string $userId Владелец
     * @param string $replyId Отклик
     * @param string $letterText Текст письма
     * @return void
     */
    #[\Override]
    public function recordBadLetter(string $userId, string $replyId, string $letterText): void
    {
        $this->badLetters[] = ['userId' => $userId, 'replyId' => $replyId, 'letterText' => $letterText];
    }
}
