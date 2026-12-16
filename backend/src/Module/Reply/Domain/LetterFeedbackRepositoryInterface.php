<?php

declare(strict_types=1);

namespace App\Module\Reply\Domain;

/**
 * Пометки владельца «плохое письмо»: такие письма пополняют набор эталонов для ночного прогона (TZ 8.6.7, 12).
 */
interface LetterFeedbackRepositoryInterface
{
    /**
     * Записывает пометку «плохое письмо».
     *
     * @param string $userId UUID владельца
     * @param string $replyId UUID отклика
     * @param string $letterText Текст письма, как он был отправлен
     * @return void
     */
    public function recordBadLetter(string $userId, string $replyId, string $letterText): void;
}
