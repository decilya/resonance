<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Letter\Infrastructure;

use App\Module\Letter\Application\LlmRequest;
use App\Module\Letter\Application\LlmUnavailableException;
use App\Module\Letter\Infrastructure\Llm\DeepSeekLlmProvider;
use App\Module\Letter\Infrastructure\Llm\OllamaLlmProvider;
use App\Shared\Infrastructure\Ollama\OllamaChatClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Тесты адаптеров языковых моделей: Ollama и DeepSeek. Сеть подменена заготовленными ответами.
 */
final class LlmProvidersTest extends TestCase
{
    /**
     * Ollama: текст письма и число токенов берутся из ответа /api/chat.
     *
     * @return void
     */
    public function testOllamaParsesAnswerAndTokens(): void
    {
        $httpClient = new MockHttpClient(new MockResponse(json_encode([
            'message' => ['content' => 'Текст письма'],
            'prompt_eval_count' => 40,
            'eval_count' => 60,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)));
        $provider = new OllamaLlmProvider(new OllamaChatClient($httpClient, 'http://ollama:11434'));

        $response = $provider->complete(new LlmRequest('qwen2.5:14b-instruct-q4_K_M', 'система', 'пользователь', 120));

        self::assertSame('Текст письма', $response->text);
        self::assertSame(100, $response->tokensUsed);
        self::assertSame('ollama', $response->providerName);
        self::assertSame('ollama', $provider->name());
        self::assertTrue($provider->supports('qwen2.5:14b-instruct-q4_K_M'));
        self::assertFalse($provider->supports('deepseek-chat'));
    }

    /**
     * Ollama: код ошибки сервера — источник недоступен.
     *
     * @return void
     */
    public function testOllamaServerErrorIsUnavailable(): void
    {
        $provider = new OllamaLlmProvider(new OllamaChatClient(new MockHttpClient(new MockResponse('', ['http_code' => 500])), 'http://ollama:11434'));

        $this->expectException(LlmUnavailableException::class);

        $provider->complete(new LlmRequest('m:1', 'с', 'п', 120));
    }

    /**
     * DeepSeek: ответ в формате OpenAI; ключ уходит в заголовке; модель берётся из настройки источника.
     *
     * @return void
     */
    public function testDeepSeekParsesAnswerAndSendsKeyAndOwnModel(): void
    {
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            self::assertSame('https://api.deepseek.com/chat/completions', $url);
            $headers = json_encode($options['headers'], JSON_THROW_ON_ERROR);
            self::assertStringContainsString('Authorization: Bearer test-key', $headers);
            $requestBody = $options['body'];
            self::assertIsString($requestBody);
            self::assertStringContainsString('"model":"deepseek-chat"', $requestBody);

            return new MockResponse(json_encode([
                'choices' => [['message' => ['content' => 'Письмо от DeepSeek']]],
                'usage' => ['total_tokens' => 321],
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        });
        $provider = new DeepSeekLlmProvider($httpClient, 'test-key', 'https://api.deepseek.com', 'deepseek-chat');

        $response = $provider->complete(new LlmRequest('qwen2.5:14b-instruct-q4_K_M', 'система', 'пользователь', 120));

        self::assertSame('Письмо от DeepSeek', $response->text);
        self::assertSame(321, $response->tokensUsed);
        self::assertSame('deepseek', $response->providerName);
        self::assertTrue($provider->supports('deepseek-chat'));
    }

    /**
     * DeepSeek без ключа не ходит в сеть и сообщает о недоступности.
     *
     * @return void
     */
    public function testDeepSeekWithoutKeyIsUnavailable(): void
    {
        $provider = new DeepSeekLlmProvider(new MockHttpClient(), '', 'https://api.deepseek.com', 'deepseek-chat');

        $this->expectException(LlmUnavailableException::class);

        $provider->complete(new LlmRequest('m', 'с', 'п', 120));
    }
}
