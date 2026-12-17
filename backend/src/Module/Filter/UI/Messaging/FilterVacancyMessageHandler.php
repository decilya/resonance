<?php

declare(strict_types=1);

namespace App\Module\Filter\UI\Messaging;

use App\Module\Filter\Application\AiFilterResponseInvalidException;
use App\Module\Filter\Application\AiFilterUnavailableException;
use App\Module\Filter\Application\FilterVacancyCommand;
use App\Module\Filter\Application\FilterVacancyHandler;
use App\Module\Filter\Domain\FilterSettingsRepositoryInterface;
use App\Module\Vacancy\Domain\VacancyRepositoryInterface;
use App\Shared\Application\Messaging\ConsumeOutcome;
use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Application\Messaging\MalformedMessageException;
use App\Shared\Application\Messaging\MessageHandlerInterface;
use App\Shared\Domain\OwnerProviderInterface;
use OutOfBoundsException;

/**
 * Адаптер сообщения vacancy.parsed: собирает вакансию, настройки и владельца и запускает отбор.
 */
final class FilterVacancyMessageHandler implements MessageHandlerInterface
{
    /**
     * @param FilterVacancyHandler $filterVacancy Обработчик отбора
     * @param VacancyRepositoryInterface $vacancies Хранилище вакансий
     * @param FilterSettingsRepositoryInterface $settings Настройки отбора владельца
     * @param OwnerProviderInterface $owner Владелец системы
     */
    public function __construct(
        private readonly FilterVacancyHandler $filterVacancy,
        private readonly VacancyRepositoryInterface $vacancies,
        private readonly FilterSettingsRepositoryInterface $settings,
        private readonly OwnerProviderInterface $owner,
    ) {
    }

    /**
     * Топик найденных вакансий.
     *
     * @return string Имя топика
     */
    #[\Override]
    public function topic(): string
    {
        return 'vacancy.parsed';
    }

    /**
     * Отбирает вакансию: недоступная модель — повтор, нарушенная форма ответа или пропавшая вакансия — постоянная неудача.
     *
     * @param InboundMessage $message Сообщение с номером вакансии
     * @return ConsumeOutcome Что делать с сообщением
     * @throws MalformedMessageException Если в сообщении нет номера вакансии
     */
    #[\Override]
    public function handle(InboundMessage $message): ConsumeOutcome
    {
        $vacancyId = $message->requireString('vacancyId');
        $ownerId = $this->owner->ownerId();

        try {
            $vacancy = $this->vacancies->getById($vacancyId);
        } catch (OutOfBoundsException $missingVacancy) {
            return ConsumeOutcome::deadLetter($missingVacancy->getMessage());
        }

        try {
            $this->filterVacancy->filterVacancy(new FilterVacancyCommand($vacancy, $this->settings->get($ownerId), $ownerId));
        } catch (AiFilterUnavailableException $unavailableModel) {
            return ConsumeOutcome::retry($unavailableModel->getMessage());
        } catch (AiFilterResponseInvalidException $invalidResponse) {
            return ConsumeOutcome::deadLetter($invalidResponse->getMessage());
        }

        return ConsumeOutcome::done();
    }
}
