<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Filter\Application\AiDecision;
use App\Module\Filter\Application\AiVacancyFilterInterface;
use App\Module\Vacancy\Domain\Vacancy;
use Throwable;

/**
 * Оценка моделью для тестов, которая всегда падает заданным исключением.
 */
final class ThrowingAiVacancyFilter implements AiVacancyFilterInterface
{
    /**
     * @param Throwable $failure Что бросать при любом обращении
     */
    public function __construct(private readonly Throwable $failure)
    {
    }

    /**
     * Бросает заданное исключение.
     *
     * @param Vacancy $vacancy Вакансия
     * @param string $rulesPrompt Текст правил
     * @return AiDecision Не возвращается
     * @throws Throwable Всегда
     */
    #[\Override]
    public function evaluate(Vacancy $vacancy, string $rulesPrompt): AiDecision
    {
        throw $this->failure;
    }
}
