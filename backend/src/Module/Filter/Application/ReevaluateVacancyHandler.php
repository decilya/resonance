<?php

declare(strict_types=1);

namespace App\Module\Filter\Application;

use App\Module\Filter\Domain\FilterSettingsRepositoryInterface;
use App\Module\Filter\Domain\VacancyEvaluationRepositoryInterface;
use App\Module\Vacancy\Domain\VacancyRepositoryInterface;
use App\Shared\Domain\OwnerProviderInterface;
use OutOfBoundsException;

/**
 * Оценивает вакансию заново по текущим настройкам отбора. Прежняя оценка снимается, иначе повторная доставка
 * вернула бы сохранённый итог; новая оценка пишет новое событие «вакансия оценена», и конвейер идёт дальше.
 *
 * Если оценка моделью не удалась, прежней оценки уже нет: команду нужно повторить.
 * Дубль отклика исключён уникальным ключом откликов, поэтому повторная оценка уже откликнутой вакансии безопасна.
 */
final class ReevaluateVacancyHandler
{
    /**
     * @param FilterVacancyHandler $filterVacancy Обработчик отбора
     * @param VacancyRepositoryInterface $vacancies Хранилище вакансий
     * @param FilterSettingsRepositoryInterface $settings Настройки отбора владельца
     * @param VacancyEvaluationRepositoryInterface $evaluations Хранилище оценок
     * @param OwnerProviderInterface $owner Владелец системы
     */
    public function __construct(
        private readonly FilterVacancyHandler $filterVacancy,
        private readonly VacancyRepositoryInterface $vacancies,
        private readonly FilterSettingsRepositoryInterface $settings,
        private readonly VacancyEvaluationRepositoryInterface $evaluations,
        private readonly OwnerProviderInterface $owner,
    ) {
    }

    /**
     * Оценивает вакансию заново.
     *
     * @param ReevaluateVacancyCommand $command Вакансия
     * @return FilterVacancyResult Новый итог отбора
     * @throws OutOfBoundsException Если вакансии нет
     * @throws AiFilterUnavailableException Если модель недоступна
     * @throws AiFilterResponseInvalidException Если модель нарушила форму ответа
     */
    public function reevaluate(ReevaluateVacancyCommand $command): FilterVacancyResult
    {
        $ownerId = $this->owner->ownerId();
        $vacancy = $this->vacancies->getById($command->vacancyId);

        $this->evaluations->delete($vacancy->id, $ownerId);

        return $this->filterVacancy->filterVacancy(new FilterVacancyCommand($vacancy, $this->settings->get($ownerId), $ownerId));
    }
}
