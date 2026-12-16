<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Outbox;

use App\Shared\Domain\EventProducerInterface;
use App\Shared\Domain\EventPublishFailedException;
use App\Shared\Domain\OperatorNotifierInterface;

/**
 * Один проход отправителя: захватить пачку, отправить в Kafka, отметить результат.
 *
 * Отправка идёт вне транзакции с рабочими данными: событие уже зафиксировано в базе,
 * а аренда защищает его от параллельной отправки другой копией.
 * Доставка «не реже одного раза»: если упасть между отправкой и отметкой, событие уйдёт
 * повторно — получатели идемпотентны (TZ 5.3).
 */
final class OutboxBatchPublisher
{
    /**
     * @param LeaseClaimRepository $claims Захват и отметки событий
     * @param EventProducerInterface $producer Отправитель в Kafka
     * @param OperatorNotifierInterface $operatorNotifier Уведомление владельца о застрявших событиях
     * @param string $instanceId Имя этой копии отправителя для пометки аренды
     */
    public function __construct(
        private readonly LeaseClaimRepository $claims,
        private readonly EventProducerInterface $producer,
        private readonly OperatorNotifierInterface $operatorNotifier,
        private readonly string $instanceId,
    ) {
    }

    /**
     * Обрабатывает одну пачку событий.
     *
     * @return PublishBatchReport Сколько отправлено, сколько повторится и сколько припарковано
     */
    public function publishPendingBatch(): PublishBatchReport
    {
        $publishedCount = 0;
        $failedCount = 0;
        $parkedCount = 0;

        foreach ($this->claims->claimBatch($this->instanceId) as $event) {
            try {
                $this->producer->send(
                    $event->topic,
                    $event->messageKey,
                    $event->bodyJson,
                    ['correlation-id' => $event->correlationId, 'event-type' => $event->eventType],
                );
                $this->claims->markPublished($event->id);
                ++$publishedCount;
            } catch (EventPublishFailedException $failure) {
                // Ошибку записываем в строку; аренда протухнет сама и даст паузу перед повтором.
                $this->claims->markFailed($event->id, $failure->getMessage());
                if ($event->attempts >= LeaseClaimRepository::MAX_ATTEMPTS) {
                    // Последняя попытка: событие больше не захватывается, зовём владельца.
                    $this->operatorNotifier->notify(sprintf(
                        'Исходящее событие %s (%s) не отправлено после %d попыток: %s',
                        $event->eventType,
                        $event->id,
                        $event->attempts,
                        $failure->getMessage(),
                    ));
                    ++$parkedCount;
                } else {
                    ++$failedCount;
                }
            }
        }

        return new PublishBatchReport($publishedCount, $failedCount, $parkedCount);
    }
}
