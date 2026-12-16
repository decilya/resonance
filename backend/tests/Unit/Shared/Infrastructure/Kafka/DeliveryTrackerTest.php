<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\Infrastructure\Kafka;

use App\Shared\Infrastructure\Kafka\DeliveryTracker;
use PHPUnit\Framework\TestCase;
use RdKafka\Message;

/**
 * Тесты трекера доставки: отчёт принимается только для ожидаемого сообщения.
 */
final class DeliveryTrackerTest extends TestCase
{
    /**
     * Отчёт с нашей меткой и без ошибки — доставка подтверждена.
     *
     * @return void
     */
    public function testMatchingSuccessReportConfirmsDelivery(): void
    {
        $tracker = new DeliveryTracker();
        $tracker->expectReport('mine');

        $tracker->recordReport($this->report('mine', RD_KAFKA_RESP_ERR_NO_ERROR));

        self::assertNull($tracker->failureReason());
    }

    /**
     * Без отчёта доставка не подтверждена: молчание брокера — это ошибка, а не успех.
     *
     * @return void
     */
    public function testNoReportMeansFailure(): void
    {
        $tracker = new DeliveryTracker();
        $tracker->expectReport('mine');

        self::assertNotNull($tracker->failureReason());
    }

    /**
     * Запоздавший отчёт прошлого сообщения (другая метка) не принимается за подтверждение нового.
     *
     * @return void
     */
    public function testForeignReportIsIgnored(): void
    {
        $tracker = new DeliveryTracker();
        $tracker->expectReport('current');

        $tracker->recordReport($this->report('previous', RD_KAFKA_RESP_ERR_NO_ERROR));

        self::assertNotNull($tracker->failureReason());
    }

    /**
     * Отчёт об ошибке нашего сообщения даёт причину отказа.
     *
     * @return void
     */
    public function testMatchingErrorReportGivesReason(): void
    {
        $tracker = new DeliveryTracker();
        $tracker->expectReport('mine');

        $tracker->recordReport($this->report('mine', RD_KAFKA_RESP_ERR__MSG_TIMED_OUT));

        self::assertNotNull($tracker->failureReason());
    }

    /**
     * Строит отчёт о доставке.
     *
     * @param string $opaque Метка сообщения
     * @param int $errorCode Код ошибки librdkafka
     * @return Message Отчёт
     */
    private function report(string $opaque, int $errorCode): Message
    {
        $report = new Message();
        $report->opaque = $opaque;
        $report->err = $errorCode;

        return $report;
    }
}
