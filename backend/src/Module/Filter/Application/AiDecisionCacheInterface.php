<?php

declare(strict_types=1);

namespace App\Module\Filter\Application;

/**
 * Быстрое хранилище решений модели (TZ 8.5.6): повторная оценка той же вакансии при тех же правилах в течение суток
 * берётся отсюда, а не считается заново.
 */
interface AiDecisionCacheInterface
{
    /**
     * Возвращает сохранённое решение либо считает и сохраняет его. Неудачная оценка (исключение) не сохраняется.
     *
     * @param string $vacancyId UUID вакансии
     * @param string $rulesPrompt Текст правил владельца (при его смене прежние решения не подходят)
     * @param callable(): AiDecision $evaluate Расчёт решения, вызывается только если сохранённого нет
     * @return AiDecision Решение
     */
    public function remember(string $vacancyId, string $rulesPrompt, callable $evaluate): AiDecision;
}
