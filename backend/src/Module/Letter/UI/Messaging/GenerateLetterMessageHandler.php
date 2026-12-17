<?php

declare(strict_types=1);

namespace App\Module\Letter\UI\Messaging;

use App\Module\Letter\Application\ActiveResumeProviderInterface;
use App\Module\Letter\Application\GenerateLetterCommand;
use App\Module\Letter\Application\GenerateLetterHandler;
use App\Module\Letter\Application\LetterRejectedException;
use App\Module\Letter\Application\LlmSpendLimitReachedException;
use App\Module\Letter\Application\LlmUnavailableException;
use App\Module\Letter\Application\NoActiveResumeException;
use App\Module\Letter\Domain\LetterSettingsRepositoryInterface;
use App\Module\Vacancy\Domain\VacancyRepositoryInterface;
use App\Shared\Application\Messaging\ConsumeOutcome;
use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Application\Messaging\MalformedMessageException;
use App\Shared\Application\Messaging\MessageHandlerInterface;
use OutOfBoundsException;

/**
 * Адаптер сообщения vacancy.filtered: для прошедшей отбор вакансии собирает резюме и настройки и пишет письмо.
 */
final class GenerateLetterMessageHandler implements MessageHandlerInterface
{
    /** Через сколько секунд вернуться к письму, когда предел расходов на платные модели исчерпан. */
    private const SPEND_LIMIT_RECHECK_SECONDS = 3600;

    /**
     * @param GenerateLetterHandler $generateLetter Обработчик генерации письма
     * @param VacancyRepositoryInterface $vacancies Хранилище вакансий
     * @param LetterSettingsRepositoryInterface $settings Настройки писем владельца
     * @param ActiveResumeProviderInterface $resumes Поставщик активного резюме
     */
    public function __construct(
        private readonly GenerateLetterHandler $generateLetter,
        private readonly VacancyRepositoryInterface $vacancies,
        private readonly LetterSettingsRepositoryInterface $settings,
        private readonly ActiveResumeProviderInterface $resumes,
    ) {
    }

    /**
     * Топик оценённых вакансий.
     *
     * @return string Имя топика
     */
    #[\Override]
    public function topic(): string
    {
        return 'vacancy.filtered';
    }

    /**
     * Пишет письмо для прошедшей вакансии; отсеянную пропускает.
     * Предел расходов откладывает сообщение на час, недоступная модель — повтор, остальное — постоянная неудача.
     *
     * @param InboundMessage $message Сообщение с номером вакансии, владельцем и признаком «прошла»
     * @return ConsumeOutcome Что делать с сообщением
     * @throws MalformedMessageException Если в сообщении нет вакансии, владельца или признака «прошла»
     */
    #[\Override]
    public function handle(InboundMessage $message): ConsumeOutcome
    {
        $vacancyId = $message->requireString('vacancyId');
        $userId = $message->requireString('userId');
        if (!$message->requireBool('passed')) {
            return ConsumeOutcome::done();
        }

        try {
            $vacancy = $this->vacancies->getById($vacancyId);
            $resume = $this->resumes->activeResumeFor($userId);
        } catch (OutOfBoundsException | NoActiveResumeException $missingSource) {
            return ConsumeOutcome::deadLetter($missingSource->getMessage());
        }

        try {
            $this->generateLetter->generateLetter(new GenerateLetterCommand($userId, $resume->resumeId, $resume->text, $vacancy, $this->settings->get($userId)));
        } catch (LlmSpendLimitReachedException $spendLimit) {
            return ConsumeOutcome::postpone($spendLimit->getMessage(), self::SPEND_LIMIT_RECHECK_SECONDS);
        } catch (LlmUnavailableException $unavailableModel) {
            return ConsumeOutcome::retry($unavailableModel->getMessage());
        } catch (LetterRejectedException $rejectedLetter) {
            return ConsumeOutcome::deadLetter($rejectedLetter->getMessage());
        }

        return ConsumeOutcome::done();
    }
}
