<?php

declare(strict_types=1);

namespace App\Module\Filter\Application;

use App\Module\Filter\Domain\HardFilterRuleInterface;
use App\Module\Filter\Domain\VacancyEvaluation;
use App\Module\Filter\Domain\VacancyEvaluationRepositoryInterface;
use App\Shared\Domain\OutboxEvent;
use App\Shared\Domain\OutboxRecorderInterface;
use App\Shared\Domain\TransactionRunnerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Отбирает вакансию: сначала простые правила по приоритету, затем (если включено) оценка моделью.
 * Результат и событие «вакансия оценена» сохраняются одной транзакцией (TZ 4.3, п. 3).
 *
 * Модель дорогая, поэтому вызывается только если вакансию не отсеяло ни одно простое правило.
 * Обращение к модели происходит до транзакции: внешних вызовов внутри транзакции быть не должно.
 */
final class FilterVacancyHandler
{
    /**
     * @param iterable<HardFilterRuleInterface> $hardRules Правила, уже отсортированные по приоритету (контейнер собирает по метке)
     * @param AiVacancyFilterInterface $aiFilter Оценка моделью
     * @param VacancyEvaluationRepositoryInterface $evaluations Хранилище оценок
     * @param OutboxRecorderInterface $outbox Запись исходящих событий
     * @param TransactionRunnerInterface $transactions Граница транзакции
     */
    public function __construct(
        private readonly iterable $hardRules,
        private readonly AiVacancyFilterInterface $aiFilter,
        private readonly VacancyEvaluationRepositoryInterface $evaluations,
        private readonly OutboxRecorderInterface $outbox,
        private readonly TransactionRunnerInterface $transactions,
    ) {
    }

    /**
     * Отбирает одну вакансию для одного владельца.
     *
     * @param FilterVacancyCommand $command Вакансия, настройки и владелец
     * @return FilterVacancyResult Прошла ли вакансия, на каком этапе и почему
     * @throws AiFilterUnavailableException Если модель недоступна
     * @throws AiFilterResponseInvalidException Если модель нарушила форму ответа
     */
    public function filterVacancy(FilterVacancyCommand $command): FilterVacancyResult
    {
        $vacancyId = $command->vacancy->id;

        // Повторная доставка: оценка пары уже есть — второй раз ни правила, ни дорогую модель не гоняем.
        $storedEvaluation = $this->evaluations->find($vacancyId, $command->userId);
        if ($storedEvaluation !== null) {
            return $this->resultFromStored($storedEvaluation);
        }

        $evaluationId = Uuid::v7()->toRfc4122();

        foreach ($this->hardRules as $rule) {
            $verdict = $rule->evaluate($command->vacancy, $command->settings);
            if ($verdict->isRejected()) {
                return $this->save(
                    $command,
                    new VacancyEvaluation($evaluationId, $vacancyId, $command->userId, false, $rule->name() . ': ' . $verdict->reason, null, null, null),
                    new FilterVacancyResult(false, FilterVacancyResult::STAGE_HARD_PREFIX . $rule->name(), $verdict->reason, null),
                );
            }
        }

        if (!$command->settings->aiFilterEnabled) {
            return $this->save(
                $command,
                new VacancyEvaluation($evaluationId, $vacancyId, $command->userId, true, null, null, null, null),
                new FilterVacancyResult(true, FilterVacancyResult::STAGE_PASSED, 'Прошла простые правила', null),
            );
        }

        $decision = $this->aiFilter->evaluate($command->vacancy, $command->settings->aiFilterPrompt);

        return $this->save(
            $command,
            new VacancyEvaluation($evaluationId, $vacancyId, $command->userId, true, null, $decision->match, $decision->score, $decision->reason),
            new FilterVacancyResult(
                $decision->match,
                $decision->match ? FilterVacancyResult::STAGE_PASSED : FilterVacancyResult::STAGE_AI_FILTER,
                $decision->reason,
                $decision->score,
            ),
        );
    }

    /**
     * Восстанавливает итог отбора по сохранённой оценке.
     *
     * @param VacancyEvaluation $evaluation Сохранённая оценка
     * @return FilterVacancyResult Итог, каким он был при первой обработке
     */
    private function resultFromStored(VacancyEvaluation $evaluation): FilterVacancyResult
    {
        if (!$evaluation->hardFilterPassed) {
            // Причина простого отсева хранится как «имя_правила: причина».
            [$ruleName, $reason] = array_pad(explode(': ', $evaluation->hardFilterReason ?? '', 2), 2, '');

            return new FilterVacancyResult(false, FilterVacancyResult::STAGE_HARD_PREFIX . $ruleName, $reason, null);
        }
        if ($evaluation->aiMatch === false) {
            return new FilterVacancyResult(false, FilterVacancyResult::STAGE_AI_FILTER, $evaluation->aiReason ?? '', $evaluation->aiScore);
        }

        return new FilterVacancyResult(true, FilterVacancyResult::STAGE_PASSED, $evaluation->aiReason ?? 'Прошла простые правила', $evaluation->aiScore);
    }

    /**
     * Сохраняет оценку и событие одной транзакцией; повторная оценка той же пары ничего не пишет.
     *
     * @param FilterVacancyCommand $command Исходное задание
     * @param VacancyEvaluation $evaluation Оценка к сохранению
     * @param FilterVacancyResult $filterResult Итог, который вернётся вызывающему
     * @return FilterVacancyResult Тот же итог
     */
    private function save(FilterVacancyCommand $command, VacancyEvaluation $evaluation, FilterVacancyResult $filterResult): FilterVacancyResult
    {
        $this->transactions->run(function () use ($command, $evaluation, $filterResult): void {
            if (!$this->evaluations->insertIfNew($evaluation)) {
                return;
            }
            $this->outbox->record(new OutboxEvent(
                'vacancy_evaluation',
                $evaluation->id,
                'vacancy.filtered',
                'vacancy.filtered',
                $command->vacancy->hhVacancyId,
                [
                    'vacancyId' => $command->vacancy->id,
                    'userId' => $command->userId,
                    'passed' => $filterResult->passed,
                    'stage' => $filterResult->stage,
                    'reason' => $filterResult->reason,
                ],
            ));
        });

        return $filterResult;
    }
}
