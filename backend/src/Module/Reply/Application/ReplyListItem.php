<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

use App\Module\Reply\Domain\ReplyStatus;
use DateTimeImmutable;

/**
 * Отклик в списке (форма replyDto из TZ 10).
 */
final readonly class ReplyListItem
{
    /**
     * @param string $id UUID отклика
     * @param string $vacancyTitle Название вакансии
     * @param string|null $companyName Работодатель
     * @param int|null $salaryFrom Зарплата от; null — не указана
     * @param int|null $salaryTo Зарплата до; null — не указана
     * @param ReplyStatus $status Состояние отклика
     * @param DateTimeImmutable|null $sentAt Когда отправлен; null — ещё не отправлен
     */
    public function __construct(
        public string $id,
        public string $vacancyTitle,
        public ?string $companyName,
        public ?int $salaryFrom,
        public ?int $salaryTo,
        public ReplyStatus $status,
        public ?DateTimeImmutable $sentAt,
    ) {
    }
}
