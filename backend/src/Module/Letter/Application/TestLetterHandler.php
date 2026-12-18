<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

use App\Module\Letter\Domain\LetterSettingsRepositoryInterface;
use App\Module\Letter\Domain\LetterValidator;
use App\Module\Letter\Domain\PromptBuilder;
use App\Module\Vacancy\Domain\VacancyRepositoryInterface;
use OutOfBoundsException;

/**
 * Пробное письмо для вакансии без создания отклика: помогает подобрать задание и тон. Делает одну попытку без
 * исправлений и показывает замечания проверки как есть, поэтому письмо, на котором настоящая генерация исправилась бы,
 * здесь покажет замечания. Расходует токены источника (в том числе платного).
 */
final class TestLetterHandler
{
    /** Таймаут письма, секунд (TZ 12). */
    private const LETTER_TIMEOUT_SECONDS = 120;

    /**
     * @param LlmProviderInterface $llm Цепочка источников моделей
     * @param PromptBuilder $promptBuilder Сборщик задания
     * @param LetterValidator $validator Проверка письма
     * @param VacancyRepositoryInterface $vacancies Хранилище вакансий
     * @param LetterSettingsRepositoryInterface $settings Настройки писем владельца
     * @param ActiveResumeProviderInterface $resumes Поставщик активного резюме
     */
    public function __construct(
        private readonly LlmProviderInterface $llm,
        private readonly PromptBuilder $promptBuilder,
        private readonly LetterValidator $validator,
        private readonly VacancyRepositoryInterface $vacancies,
        private readonly LetterSettingsRepositoryInterface $settings,
        private readonly ActiveResumeProviderInterface $resumes,
    ) {
    }

    /**
     * Пишет пробное письмо.
     *
     * @param string $userId UUID владельца
     * @param string $vacancyId UUID вакансии
     * @return TestLetterResult Письмо, источник, токены и замечания
     * @throws OutOfBoundsException Если вакансии нет
     * @throws NoActiveResumeException Если нет активного резюме
     * @throws LlmUnavailableException Если модель недоступна
     */
    public function testLetter(string $userId, string $vacancyId): TestLetterResult
    {
        $vacancy = $this->vacancies->getById($vacancyId);
        $letterSettings = $this->settings->get($userId);
        $prompt = $this->promptBuilder->build(
            $letterSettings->systemPrompt,
            $letterSettings->aiInstructions,
            $letterSettings->tone,
            $this->resumes->activeResumeFor($userId)->text,
            $vacancy,
            [],
        );

        $response = $this->llm->complete(new LlmRequest($letterSettings->model, $prompt->systemMessage, $prompt->userMessage, self::LETTER_TIMEOUT_SECONDS));
        $validation = $this->validator->validate($response->text, $vacancy->codeWord);

        return new TestLetterResult($validation->text, $response->providerName, $response->tokensUsed, $validation->violations);
    }
}
