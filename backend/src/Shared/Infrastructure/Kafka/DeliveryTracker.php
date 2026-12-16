<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Kafka;

use RdKafka\Message;

/**
 * Запоминает итог доставки последнего сообщения по отчёту брокера.
 *
 * Отчёт приходит в колбэке librdkafka во время flush(); трекер хранит его,
 * чтобы продюсер после flush мог узнать, подтверждена ли доставка.
 */
final class DeliveryTracker
{
    private bool $reportReceived = false;

    private ?string $failureText = null;

    /**
     * Сбрасывает состояние перед отправкой нового сообщения.
     *
     * @return void
     */
    public function expectReport(): void
    {
        $this->reportReceived = false;
        $this->failureText = null;
    }

    /**
     * Принимает отчёт о доставке из колбэка librdkafka.
     *
     * @param Message $report Отчёт: err — код ошибки или NO_ERROR
     * @return void
     */
    public function recordReport(Message $report): void
    {
        $this->reportReceived = true;
        $this->failureText = $report->err === RD_KAFKA_RESP_ERR_NO_ERROR ? null : $report->errstr();
    }

    /**
     * Причина, по которой доставка не подтверждена.
     *
     * @return string|null Текст причины либо null, если брокер подтвердил доставку
     */
    public function failureReason(): ?string
    {
        if (!$this->reportReceived) {
            return 'нет отчёта о доставке за отведённое время';
        }

        return $this->failureText;
    }
}
