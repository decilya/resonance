<?php

declare(strict_types=1);

namespace App\Module\Reply\Domain;

use DateTimeImmutable;

/**
 * Отклик в том виде, в каком он нужен для отправки: письмо, адрес вакансии и номер резюме на hh.ru.
 */
final class ReplyToSend
{
    /**
     * @param string $replyId UUID отклика
     * @param string $userId UUID владельца
     * @param ReplyStatus $status Текущее состояние
     * @param DateTimeImmutable $availableAt Не раньше какого момента можно отправлять
     * @param string $letterText Итоговый текст письма
     * @param string $vacancyUrl Адрес вакансии на hh.ru
     * @param string|null $hhResumeId Номер резюме на hh.ru; null — резюме не привязано, hh.ru выберет по умолчанию
     */
    public function __construct(
        public readonly string $replyId,
        public readonly string $userId,
        public readonly ReplyStatus $status,
        public readonly DateTimeImmutable $availableAt,
        public readonly string $letterText,
        public readonly string $vacancyUrl,
        public readonly ?string $hhResumeId,
    ) {
    }
}
