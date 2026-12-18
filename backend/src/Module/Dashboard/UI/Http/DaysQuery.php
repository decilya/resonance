<?php

declare(strict_types=1);

namespace App\Module\Dashboard\UI\Http;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Параметры запроса графика и причин отсева: за сколько последних дней (по умолчанию 30).
 */
final readonly class DaysQuery
{
    /** Наибольший период, дней: год. */
    private const int MAX_DAYS = 365;

    /**
     * @param int $days Сколько последних дней, включая сегодняшний (1–365)
     */
    public function __construct(
        #[Assert\Range(min: 1, max: self::MAX_DAYS)]
        public int $days = 30,
    ) {
    }
}
