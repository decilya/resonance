<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Открытый интерфейс модуля откликов: поставить отклик «в очереди» с готовым письмом.
 * Реализация живёт в модуле Reply (TZ 4.2, правило 1: общение между частями — через объявленный интерфейс).
 */
interface ReplyQueueInterface
{
    /**
     * Создаёт отклик в состоянии «в очереди».
     *
     * @param string $userId UUID владельца
     * @param string $resumeId UUID резюме
     * @param string $vacancyId UUID вакансии
     * @param string $letterText Итоговый текст письма с контактами
     * @return QueuedReply Номер отклика и признак «создан сейчас» (повторная постановка той же пары не создаёт второй)
     */
    public function enqueue(string $userId, string $resumeId, string $vacancyId, string $letterText): QueuedReply;
}
