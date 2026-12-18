<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\Infrastructure\Ollama;

use App\Shared\Infrastructure\Ollama\OllamaChatClient;
use App\Shared\Infrastructure\Ollama\OllamaUnavailableException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Тесты общего клиента Ollama: разбор ответа, расход токенов и перевод любых сбоев в одно исключение.
 */
final class OllamaChatClientTest extends TestCase
{
    /**
     * Текст ответа и расход токенов (вопрос и ответ) читаются из ответа Ollama.
     *
     * @return void
     */
    public function testReplyContentAndTokensAreRead(): void
    {
        $reply = $this->client(new MockResponse('{"message":{"content":"Привет"},"prompt_eval_count":30,"eval_count":12}'))->chat(['model' => 'm'], 5);

        self::assertSame('Привет', $reply->content);
        self::assertSame(42, $reply->tokensUsed);
    }

    /**
     * Ответ без счётчиков токенов считается нулевым расходом.
     *
     * @return void
     */
    public function testMissingTokenCountersMeanZeroUsage(): void
    {
        self::assertSame(0, $this->client(new MockResponse('{"message":{"content":"ok"}}'))->chat([], 5)->tokensUsed);
    }

    /**
     * Любой сбой — код ошибки, не JSON, ответ без текста модели — это OllamaUnavailableException, а не «сырое» исключение клиента.
     *
     * @param MockResponse $response Ответ сервера
     * @return void
     */
    #[DataProvider('brokenResponses')]
    public function testEveryFailureBecomesUnavailableException(MockResponse $response): void
    {
        $this->expectException(OllamaUnavailableException::class);

        $this->client($response)->chat([], 5);
    }

    /**
     * Испорченные ответы.
     *
     * @return iterable<string, array{MockResponse}> Ответы
     */
    public static function brokenResponses(): iterable
    {
        yield 'код ошибки сервера' => [new MockResponse('', ['http_code' => 500])];
        yield 'тело не JSON' => [new MockResponse('<html>bad gateway</html>')];
        yield 'нет текста модели' => [new MockResponse('{"message":{}}')];
        yield 'обрыв соединения' => [new MockResponse('', ['error' => 'connection reset'])];
    }

    /**
     * Клиент над заготовкой ответа.
     *
     * @param MockResponse $response Ответ сервера
     * @return OllamaChatClient Клиент
     */
    private function client(MockResponse $response): OllamaChatClient
    {
        return new OllamaChatClient(new MockHttpClient($response), 'http://ollama:11434');
    }
}
