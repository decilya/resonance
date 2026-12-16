<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Итог попытки занять место в скользящем окне суточного предела откликов.
 */
final class ReplyWindowReservation
{
    /**
     * @param bool $granted true, если место занято и отправлять можно
     * @param string $reservationId Номер резервации (для возврата места); пусто при отказе
     * @param int $usedCount Сколько откликов в окне с учётом этого (при отказе — сколько уже занято)
     * @param int $secondsUntilFree Через сколько секунд освободится место при отказе; 0, если место занято
     */
    public function __construct(
        public readonly bool $granted,
        public readonly string $reservationId,
        public readonly int $usedCount,
        public readonly int $secondsUntilFree,
    ) {
    }
}
