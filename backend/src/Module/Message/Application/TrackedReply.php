<?php

declare(strict_types=1);

namespace App\Module\Message\Application;

/**
 * Отправленный отклик, по которому проверяется переписка.
 */
final readonly class TrackedReply
{
    /**
     * @param string $replyId UUID отклика
     * @param string $userId UUID владельца
     * @param string $hhVacancyId Номер вакансии на hh.ru: по нему находится чат отклика
     * @param string $vacancyUrl Ссылка на вакансию (для уведомления)
     */
    public function __construct(
        public string $replyId,
        public string $userId,
        public string $hhVacancyId,
        public string $vacancyUrl,
    ) {
    }
}
