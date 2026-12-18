<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Message\Infrastructure;

use App\Module\Message\Domain\MessageType;
use App\Module\Message\Infrastructure\OllamaAiMessageClassifier;
use App\Shared\Infrastructure\Ollama\OllamaChatClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Тесты определения типа сообщения моделью: допустимые типы принимаются, всё прочее — «прочее».
 */
final class OllamaAiMessageClassifierTest extends TestCase
{
    /**
     * Допустимый тип из ответа модели принимается.
     *
     * @return void
     */
    public function testValidTypeIsAccepted(): void
    {
        self::assertSame(MessageType::Survey, $this->classifierAnswering(['type' => 'survey'])->classify('Заполните форму'));
    }

    /**
     * Неизвестный тип, нарушенная форма и сбой сети дают «прочее»: ошибка модели не должна терять сообщение.
     *
     * @return void
     */
    public function testUnknownShapeAndFailuresFallBackToOther(): void
    {
        self::assertSame(MessageType::Other, $this->classifierAnswering(['type' => 'мусор'])->classify('текст'));
        self::assertSame(MessageType::Other, $this->classifierAnswering(['foo' => 'bar'])->classify('текст'));

        $broken = new OllamaAiMessageClassifier(new OllamaChatClient(new MockHttpClient(new MockResponse('', ['http_code' => 500])), 'http://ollama:11434'), 'm');
        self::assertSame(MessageType::Other, $broken->classify('текст'));
    }

    /**
     * Собирает классификатор, которому «модель» отвечает заданным JSON.
     *
     * @param array<string, mixed> $modelJson Ответ модели
     * @return OllamaAiMessageClassifier Классификатор
     */
    private function classifierAnswering(array $modelJson): OllamaAiMessageClassifier
    {
        $answer = json_encode(['message' => ['content' => json_encode($modelJson, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return new OllamaAiMessageClassifier(new OllamaChatClient(new MockHttpClient(new MockResponse($answer)), 'http://ollama:11434'), 'm');
    }
}
