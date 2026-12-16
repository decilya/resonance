<?php

declare(strict_types=1);

namespace App\Module\Reply\UI\Http;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Тело запроса PUT /settings/pacing: промежуток между откликами — от 10 до 600 секунд (TZ 6.4).
 */
final class PacingSettingsPayload
{
    /**
     * @param int $minGapSeconds Наименьший промежуток, секунд
     * @param int $maxGapSeconds Наибольший промежуток, секунд
     * @param bool $nightPauseEnabled Откладывать ли отправку с 23:00 до 07:00 по Москве
     */
    public function __construct(
        #[Assert\Range(min: 10, max: 600)]
        public readonly int $minGapSeconds,
        #[Assert\Range(min: 10, max: 600)]
        public readonly int $maxGapSeconds,
        public readonly bool $nightPauseEnabled,
    ) {
    }

    /**
     * Проверяет, что наименьший промежуток не больше наибольшего.
     *
     * @param ExecutionContextInterface $context Контекст проверки
     * @return void
     */
    #[Assert\Callback]
    public function validateBoundsOrder(ExecutionContextInterface $context): void
    {
        if ($this->minGapSeconds > $this->maxGapSeconds) {
            $context->buildViolation('Наименьший промежуток не может быть больше наибольшего')->atPath('minGapSeconds')->addViolation();
        }
    }
}
