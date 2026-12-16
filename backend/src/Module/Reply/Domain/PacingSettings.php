<?php

declare(strict_types=1);

namespace App\Module\Reply\Domain;

use InvalidArgumentException;

/**
 * Настройки распределения откликов во времени (user_settings.pacing_*, night_pause_enabled).
 */
final class PacingSettings
{
    /** Наименьший допустимый минимальный промежуток, секунд (CHECK в базе). */
    public const MIN_ALLOWED_GAP_SECONDS = 10;

    /** Наибольший допустимый максимальный промежуток, секунд (CHECK в базе). */
    public const MAX_ALLOWED_GAP_SECONDS = 600;

    /**
     * @param int $minGapSeconds Наименьший промежуток между откликами, секунд (от 10)
     * @param int $maxGapSeconds Наибольший промежуток, секунд (до 600, не меньше наименьшего)
     * @param bool $nightPauseEnabled Откладывать ли отправку с 23:00 до 07:00 по Москве
     * @throws InvalidArgumentException Если границы вне допустимых или перепутаны
     */
    public function __construct(
        public readonly int $minGapSeconds,
        public readonly int $maxGapSeconds,
        public readonly bool $nightPauseEnabled,
    ) {
        if ($minGapSeconds < self::MIN_ALLOWED_GAP_SECONDS || $maxGapSeconds > self::MAX_ALLOWED_GAP_SECONDS) {
            throw new InvalidArgumentException('Промежуток между откликами должен быть от 10 до 600 секунд');
        }
        if ($minGapSeconds > $maxGapSeconds) {
            throw new InvalidArgumentException('Наименьший промежуток больше наибольшего');
        }
    }
}
