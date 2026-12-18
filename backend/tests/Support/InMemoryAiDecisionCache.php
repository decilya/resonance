<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Filter\Application\AiDecision;
use App\Module\Filter\Application\AiDecisionCacheInterface;

/**
 * Кэш решений модели в памяти для тестов (срок хранения не моделируется).
 */
final class InMemoryAiDecisionCache implements AiDecisionCacheInterface
{
    /** @var array<string, AiDecision> Решения по ключу «вакансия и правила» */
    private array $decisions = [];

    /**
     * Возвращает сохранённое решение либо считает и сохраняет.
     *
     * @param string $vacancyId Вакансия
     * @param string $rulesPrompt Правила
     * @param callable(): AiDecision $evaluate Расчёт
     * @return AiDecision Решение
     */
    #[\Override]
    public function remember(string $vacancyId, string $rulesPrompt, callable $evaluate): AiDecision
    {
        return $this->decisions[$vacancyId . '|' . $rulesPrompt] ??= $evaluate();
    }
}
