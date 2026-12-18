<?php

declare(strict_types=1);

namespace App\Module\Filter\Application;

/**
 * Итог отбора вакансии: прошла или нет, на каком этапе, почему.
 */
final readonly class FilterVacancyResult
{
    /** Этап: вакансия прошла все проверки. */
    public const string STAGE_PASSED = 'passed';

    /** Этап: отсев оценкой модели. */
    public const string STAGE_AI_FILTER = 'ai_filter';

    /** Префикс этапа отсева простым правилом: «hard:имя_правила». */
    public const string STAGE_HARD_PREFIX = 'hard:';

    /**
     * @param bool $passed true, если вакансия прошла отбор
     * @param string $stage Этап: passed, ai_filter или hard:имя_правила
     * @param string $reason Причина решения для владельца
     * @param int|null $aiScore Оценка модели; null, если модель не вызывалась
     */
    public function __construct(
        public bool $passed,
        public string $stage,
        public string $reason,
        public ?int $aiScore,
    ) {
    }
}
