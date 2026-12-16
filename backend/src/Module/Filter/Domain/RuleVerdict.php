<?php

declare(strict_types=1);

namespace App\Module\Filter\Domain;

/**
 * Вердикт жёсткого правила: вакансия подходит или отсеяна с причиной.
 *
 * Вместо null/строки у правила явный объект с состоянием, поэтому «подходит»
 * нельзя спутать с «причина не заполнена».
 */
final class RuleVerdict
{
    /**
     * @param bool $rejected true, если правило отсеяло вакансию
     * @param string $reason Причина отсева; пусто, когда вакансия подходит
     */
    private function __construct(
        private readonly bool $rejected,
        public readonly string $reason,
    ) {
    }

    /**
     * Вакансия подходит по этому правилу.
     *
     * @return self Вердикт «подходит»
     */
    public static function pass(): self
    {
        return new self(false, '');
    }

    /**
     * Вакансия отсеяна.
     *
     * @param string $reason Подробная причина для владельца
     * @return self Вердикт «отсеяна»
     */
    public static function reject(string $reason): self
    {
        return new self(true, $reason);
    }

    /**
     * Отсеяна ли вакансия.
     *
     * @return bool true, если правило отсеяло вакансию
     */
    public function isRejected(): bool
    {
        return $this->rejected;
    }
}
