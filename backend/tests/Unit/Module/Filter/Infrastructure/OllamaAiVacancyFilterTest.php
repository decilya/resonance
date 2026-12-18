<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Filter\Infrastructure;

use App\Module\Filter\Application\AiFilterResponseInvalidException;
use App\Module\Filter\Application\AiFilterUnavailableException;
use App\Module\Filter\Infrastructure\OllamaAiVacancyFilter;
use App\Shared\Infrastructure\Ollama\OllamaChatClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Tests\Support\VacancyFactory;

/**
 * Тесты оценки вакансии моделью через Ollama (TZ 8.5).
 *
 * Форма ответа задаётся средствами Ollama (поле format), при нарушении формы
 * делается одна повторная попытка, затем исключение.
 */
final class OllamaAiVacancyFilterTest extends TestCase
{
    private const string BASE_URL = 'http://ollama:11434';

    /**
     * Корректный ответ превращается в решение; запрос содержит модель, схему ответа и правила владельца.
     *
     * @return void
     */
    public function testValidAnswerBecomesDecisionAndRequestCarriesSchema(): void
    {
        $requestCount = 0;
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$requestCount): MockResponse {
            ++$requestCount;
            $requestBody = $options['body'];
            self::assertIsString($requestBody);
            self::assertStringContainsString('"model":"qwen2.5:7b-instruct-q4_K_M"', $requestBody);
            self::assertStringContainsString('"stream":false', $requestBody);
            // Форма ответа задаётся схемой в поле format: обязательные поля перечислены.
            self::assertStringContainsString('"required":["match","score","reason"]', $requestBody);
            // Кириллица в JSON экранирована, поэтому тексты сверяем по раскодированному телу.
            $readableBody = json_decode($requestBody, true, 512, JSON_THROW_ON_ERROR);
            $readableText = json_encode($readableBody, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            self::assertStringContainsString('Ищу Symfony, удалённо', $readableText);
            self::assertStringContainsString('Symfony-разработчик', $readableText);

            return $this->ollamaAnswer(['match' => true, 'score' => 77, 'reason' => 'подходит по стеку']);
        });
        $filter = new OllamaAiVacancyFilter(new OllamaChatClient($httpClient, self::BASE_URL), 'qwen2.5:7b-instruct-q4_K_M');

        $decision = $filter->evaluate(VacancyFactory::create(title: 'Symfony-разработчик'), 'Ищу Symfony, удалённо');

        self::assertTrue($decision->match);
        self::assertSame(77, $decision->score);
        self::assertSame('подходит по стеку', $decision->reason);
        self::assertSame(1, $requestCount);
    }

    /**
     * Нарушение формы ответа один раз прощается: вторая попытка успешна.
     *
     * @return void
     */
    public function testInvalidShapeIsRetriedOnce(): void
    {
        $answers = [
            $this->ollamaAnswer(['match' => 'maybe']),
            $this->ollamaAnswer(['match' => false, 'score' => 10, 'reason' => 'не подходит']),
        ];
        $filter = new OllamaAiVacancyFilter(new OllamaChatClient(new MockHttpClient($answers), self::BASE_URL), 'm');

        $decision = $filter->evaluate(VacancyFactory::create(), 'правила');

        self::assertFalse($decision->match);
        self::assertSame(10, $decision->score);
    }

    /**
     * Две подряд невалидные формы — исключение, сообщение уйдёт в очередь необработанных.
     *
     * @return void
     */
    public function testTwoInvalidShapesThrow(): void
    {
        $answers = [$this->ollamaAnswer(['foo' => 'bar']), $this->ollamaAnswer(['match' => true, 'score' => 500, 'reason' => 'x'])];
        $filter = new OllamaAiVacancyFilter(new OllamaChatClient(new MockHttpClient($answers), self::BASE_URL), 'm');

        $this->expectException(AiFilterResponseInvalidException::class);

        $filter->evaluate(VacancyFactory::create(), 'правила');
    }

    /**
     * Ответ сервера с ошибкой — модель недоступна (временная неудача).
     *
     * @return void
     */
    public function testServerErrorMeansUnavailable(): void
    {
        $filter = new OllamaAiVacancyFilter(new OllamaChatClient(new MockHttpClient(new MockResponse('', ['http_code' => 500])), self::BASE_URL), 'm');

        $this->expectException(AiFilterUnavailableException::class);

        $filter->evaluate(VacancyFactory::create(), 'правила');
    }

    /**
     * Собирает ответ Ollama /api/chat, где в message.content лежит JSON решения.
     *
     * @param array<string, mixed> $decisionJson Содержимое, которое «вернула модель»
     * @return MockResponse Ответ Ollama
     */
    private function ollamaAnswer(array $decisionJson): MockResponse
    {
        return new MockResponse(json_encode(
            ['message' => ['role' => 'assistant', 'content' => json_encode($decisionJson, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ));
    }
}
