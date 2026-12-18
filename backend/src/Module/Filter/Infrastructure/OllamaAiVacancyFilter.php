<?php

declare(strict_types=1);

namespace App\Module\Filter\Infrastructure;

use App\Module\Filter\Application\AiDecision;
use App\Module\Filter\Application\AiFilterResponseInvalidException;
use App\Module\Filter\Application\AiFilterUnavailableException;
use App\Module\Filter\Application\AiVacancyFilterInterface;
use App\Module\Vacancy\Domain\Vacancy;
use App\Shared\Infrastructure\Ollama\OllamaChatClient;
use App\Shared\Infrastructure\Ollama\OllamaUnavailableException;
use JsonException;

/**
 * Оценка вакансии локальной моделью через Ollama (/api/chat).
 *
 * Форма ответа (match, score, reason) задаётся средствами Ollama — полем format со схемой,
 * а не просьбой в тексте. Если модель всё же нарушила форму, делается одна повторная попытка
 * (TZ 8.5.3), затем исключение: сообщение уйдёт в очередь необработанных.
 */
final readonly class OllamaAiVacancyFilter implements AiVacancyFilterInterface
{
    /** Таймаут оценки вакансии, секунд (TZ 12). */
    private const int TIMEOUT_SECONDS = 30;

    /** Сколько знаков описания отдаём модели: хвост редко важен, а контекст у модели ограничен. */
    private const int DESCRIPTION_LIMIT_CHARACTERS = 6000;

    /**
     * @param OllamaChatClient $chat Обращение к Ollama
     * @param string $model Модель оценки (7B)
     */
    public function __construct(
        private OllamaChatClient $chat,
        private string $model,
    ) {
    }

    /**
     * Оценивает вакансию моделью.
     *
     * @param Vacancy $vacancy Вакансия
     * @param string $rulesPrompt Свободный текст правил владельца
     * @return AiDecision Решение модели
     * @throws AiFilterUnavailableException Если Ollama недоступна или ответила ошибкой
     * @throws AiFilterResponseInvalidException Если модель дважды нарушила форму ответа
     */
    #[\Override]
    public function evaluate(Vacancy $vacancy, string $rulesPrompt): AiDecision
    {
        $requestBody = [
            'model' => $this->model,
            'stream' => false,
            'format' => $this->answerSchema(),
            'options' => ['temperature' => 0],
            'messages' => [
                ['role' => 'system', 'content' => $this->systemInstruction()],
                ['role' => 'user', 'content' => $this->userMessage($vacancy, $rulesPrompt)],
            ],
        ];

        try {
            return $this->parseDecision($this->askModel($requestBody));
        } catch (AiFilterResponseInvalidException) {
            // Форма ответа нарушена: одна повторная попытка (TZ 8.5.3); если и она неудачна, ошибка уходит наверх.
            return $this->parseDecision($this->askModel($requestBody));
        }
    }

    /**
     * Спрашивает модель и возвращает текст ответа.
     *
     * @param array<string, mixed> $requestBody Тело запроса
     * @return string Текст ответа модели
     * @throws AiFilterUnavailableException Если Ollama недоступна
     */
    private function askModel(array $requestBody): string
    {
        try {
            return $this->chat->chat($requestBody, self::TIMEOUT_SECONDS)->content;
        } catch (OllamaUnavailableException $failure) {
            throw new AiFilterUnavailableException($failure->getMessage(), 0, $failure);
        }
    }

    /**
     * Разбирает ответ модели в решение.
     *
     * @param string $modelContent Текст ответа модели
     * @return AiDecision Решение
     * @throws AiFilterResponseInvalidException Если ответ нарушает заданную форму
     */
    private function parseDecision(string $modelContent): AiDecision
    {
        try {
            $parsedAnswer = json_decode($modelContent, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException $notJson) {
            throw new AiFilterResponseInvalidException('Модель ответила не JSON', 0, $notJson);
        }

        $match = is_array($parsedAnswer) ? ($parsedAnswer['match'] ?? null) : null;
        $score = is_array($parsedAnswer) ? ($parsedAnswer['score'] ?? null) : null;
        $reason = is_array($parsedAnswer) ? ($parsedAnswer['reason'] ?? null) : null;
        if (!is_bool($match) || !is_int($score) || $score < 0 || $score > 100 || !is_string($reason) || $reason === '') {
            throw new AiFilterResponseInvalidException('Ответ модели не соответствует заданной форме');
        }

        return new AiDecision($match, $score, $reason);
    }

    /**
     * Схема ответа для параметра format Ollama.
     *
     * @return array<string, mixed> JSON Schema ответа
     */
    private function answerSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'match' => ['type' => 'boolean'],
                'score' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                'reason' => ['type' => 'string'],
            ],
            'required' => ['match', 'score', 'reason'],
        ];
    }

    /**
     * Системная инструкция модели.
     *
     * @return string Текст инструкции
     */
    private function systemInstruction(): string
    {
        return 'Ты помогаешь соискателю отбирать вакансии. Тебе дадут правила соискателя и вакансию. '
            . 'Реши, подходит ли вакансия: match — true или false, score — целое от 0 до 100 (насколько вакансия подходит), '
            . 'reason — одно-два предложения на русском, почему. Отвечай только JSON заданной формы.';
    }

    /**
     * Сообщение пользователя: правила владельца и описание вакансии.
     *
     * @param Vacancy $vacancy Вакансия
     * @param string $rulesPrompt Правила владельца
     * @return string Текст сообщения
     */
    private function userMessage(Vacancy $vacancy, string $rulesPrompt): string
    {
        return sprintf(
            "Правила соискателя:\n%s\n\nВакансия: %s\nКомпания: %s\nГород: %s\nЗарплата: %s\n\nОписание:\n%s",
            $rulesPrompt,
            $vacancy->title,
            $vacancy->companyName ?? 'не указана',
            $vacancy->city ?? 'не указан',
            $vacancy->salary->isUnspecified()
                ? 'не указана'
                : sprintf('от %s до %s %s', $vacancy->salary->from ?? '—', $vacancy->salary->to ?? '—', $vacancy->salary->currency ?? ''),
            mb_substr($vacancy->description, 0, self::DESCRIPTION_LIMIT_CHARACTERS),
        );
    }
}
