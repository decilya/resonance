<?php

declare(strict_types=1);

namespace App\Module\Filter\Infrastructure;

use App\Module\Filter\Application\AiDecision;
use App\Module\Filter\Application\AiDecisionCacheInterface;
use App\Module\Filter\Application\AiVacancyFilterInterface;
use App\Module\Vacancy\Domain\Vacancy;

/**
 * Оценка моделью с суточным кэшем (TZ 8.5.6): повторная оценка той же вакансии при тех же правилах — из хранилища.
 * Работает и для пробной оценки, и для повторной оценки командой app:vacancy:reevaluate.
 */
final class CachedAiVacancyFilter implements AiVacancyFilterInterface
{
    /**
     * @param AiVacancyFilterInterface $inner Настоящая оценка моделью
     * @param AiDecisionCacheInterface $cache Хранилище решений
     */
    public function __construct(
        private readonly AiVacancyFilterInterface $inner,
        private readonly AiDecisionCacheInterface $cache,
    ) {
    }

    /**
     * Оценивает вакансию, обращаясь к модели только при отсутствии сохранённого решения.
     *
     * @param Vacancy $vacancy Вакансия
     * @param string $rulesPrompt Текст правил владельца
     * @return AiDecision Решение модели
     */
    #[\Override]
    public function evaluate(Vacancy $vacancy, string $rulesPrompt): AiDecision
    {
        return $this->cache->remember($vacancy->id, $rulesPrompt, fn (): AiDecision => $this->inner->evaluate($vacancy, $rulesPrompt));
    }
}
