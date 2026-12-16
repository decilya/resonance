<?php

declare(strict_types=1);

namespace App\Module\Filter\Application;

/**
 * Итог отбора вакансии: прошла или нет, на каком этапе, почему.
 */
final class FilterVacancyResult
{
    /** Этап: вакансия прошла все проверки. */
    public const STAGE_PASSED = 'passed';

    /** Этап: отсев оценкой модели. */
    public const STAGE_AI_FILTER = 'ai_filter';

    /** Префикс этапа отсева простым правилом: «hard:имя_правила». */
    public const STAGE_HARD_PREFIX = 'hard:';

    /**
     * @param bool $passed true, если вакансия прошла отбор
     * @param string $stage Этап: passed, ai_filter или hard:имя_правила
     * @param string $reason Причина решения для владельца
     * @param int|null $aiScore Оценка модели; null, если модель не вызывалась
     */
    public function __construct(
        public readonly bool $passed,
        public readonly string $stage,
        public readonly string $reason,
        public readonly ?int $aiScore,
    ) {
    }
}
