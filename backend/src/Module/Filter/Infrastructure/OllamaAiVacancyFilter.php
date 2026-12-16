<?php

declare(strict_types=1);

namespace App\Module\Filter\Infrastructure;

use App\Module\Filter\Application\AiDecision;
use App\Module\Filter\Application\AiFilterResponseInvalidException;
use App\Module\Filter\Application\AiFilterUnavailableException;
use App\Module\Filter\Application\AiVacancyFilterInterface;
use App\Module\Vacancy\Domain\Vacancy;
use JsonException;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Оценка вакансии локальной моделью через Ollama (/api/chat).
 *
 * Форма ответа (match, score, reason) задаётся средствами Ollama — полем format со схемой,
 * а не просьбой в тексте. Если модель всё же нарушила форму, делается одна повторная попытка
 * (TZ 8.5.3), затем исключение: сообщение уйдёт в очередь необработанных.
 */
final class OllamaAiVacancyFilter implements AiVacancyFilterInterface
{
    /** Сколько попыток при нарушении формы ответа: основная и одна повторная. */
    private const MAX_ATTEMPTS = 2;

    /** Таймаут оценки вакансии, секунд (TZ 12). */
    private const TIMEOUT_SECONDS = 30;

    /** Сколько знаков описания отдаём модели: хвост редко важен, а контекст у модели ограничен. */
    private const DESCRIPTION_LIMIT_CHARACTERS = 6000;

    /**
     * @param HttpClientInterface $httpClient HTTP-клиент
     * @param string $ollamaBaseUrl Адрес Ollama, например http://ollama:11434
     * @param string $model Модель оценки (7B)
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $ollamaBaseUrl,
        private readonly string $model,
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

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; ++$attempt) {
            $decision = $this->parseDecision($this->askModel($requestBody));
            if ($decision !== null) {
                return $decision;
            }
        }

        throw new AiFilterResponseInvalidException('Модель дважды ответила не в заданной форме');
    }

    /**
     * Отправляет запрос в Ollama и возвращает текст ответа модели.
     *
     * @param array<string, mixed> $requestBody Тело запроса /api/chat
     * @return string Содержимое сообщения модели
     * @throws AiFilterUnavailableException При сетевой ошибке, коде 4xx/5xx или пустом ответе
     */
    private function askModel(array $requestBody): string
    {
        try {
            $response = $this->httpClient->request('POST', rtrim($this->ollamaBaseUrl, '/') . '/api/chat', [
                'json' => $requestBody,
                'timeout' => self::TIMEOUT_SECONDS,
            ]);
            if ($response->getStatusCode() >= 400) {
                throw new AiFilterUnavailableException(sprintf('Ollama ответила кодом %d', $response->getStatusCode()));
            }
            $answer = $response->toArray();
        } catch (TransportException | JsonException $failure) {
            throw new AiFilterUnavailableException('Ollama недоступна: ' . $failure->getMessage(), 0, $failure);
        }

        $message = $answer['message'] ?? null;
        $content = is_array($message) ? ($message['content'] ?? null) : null;
        if (!is_string($content)) {
            throw new AiFilterUnavailableException('Ollama вернула ответ без текста модели');
        }

        return $content;
    }

    /**
     * Разбирает ответ модели в решение, проверяя типы и диапазон оценки.
     *
     * @param string $modelContent Текст ответа модели (ожидается JSON по схеме)
     * @return AiDecision|null Решение либо null, если форма нарушена (для этого и нужен повтор)
     */
    private function parseDecision(string $modelContent): ?AiDecision
    {
        try {
            $parsedAnswer = json_decode($modelContent, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (!is_array($parsedAnswer)) {
            return null;
        }

        $match = $parsedAnswer['match'] ?? null;
        $score = $parsedAnswer['score'] ?? null;
        $reason = $parsedAnswer['reason'] ?? null;
        if (!is_bool($match) || !is_int($score) || $score < 0 || $score > 100 || !is_string($reason) || $reason === '') {
            return null;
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
