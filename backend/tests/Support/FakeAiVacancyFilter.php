<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Filter\Application\AiDecision;
use App\Module\Filter\Application\AiVacancyFilterInterface;
use App\Module\Vacancy\Domain\Vacancy;

/**
 * Оценка моделью для тестов: возвращает заданное решение и считает вызовы.
 */
final class FakeAiVacancyFilter implements AiVacancyFilterInterface
{
    public int $callCount = 0;

    /**
     * @param AiDecision $decision Решение, которое «примет модель»
     */
    public function __construct(private readonly AiDecision $decision)
    {
    }

    /**
     * Запоминает вызов и отдаёт заданное решение.
     *
     * @param Vacancy $vacancy Вакансия
     * @param string $rulesPrompt Правила владельца
     * @return AiDecision Заданное решение
     */
    #[\Override]
    public function evaluate(Vacancy $vacancy, string $rulesPrompt): AiDecision
    {
        ++$this->callCount;

        return $this->decision;
    }
}
