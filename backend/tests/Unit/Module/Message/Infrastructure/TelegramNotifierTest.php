<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Message\Infrastructure;

use App\Module\Message\Infrastructure\TelegramNotifier;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Тесты Telegram-уведомителя: форма запроса, отключение без настроек и устойчивость к сбоям.
 */
final class TelegramNotifierTest extends TestCase
{
    /**
     * Сообщение уходит в sendMessage бота с номером чата и без предпросмотра ссылок.
     *
     * @return void
     */
    public function testSendsMessageToBotApi(): void
    {
        $requestCount = 0;
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$requestCount): MockResponse {
            ++$requestCount;
            self::assertSame('POST', $method);
            self::assertSame('https://api.telegram.org/bot123:ABC/sendMessage', $url);
            $requestBody = $options['body'];
            self::assertIsString($requestBody);
            self::assertEquals(['chat_id' => '555', 'text' => 'Привет', 'disable_web_page_preview' => true], json_decode($requestBody, true, 512, JSON_THROW_ON_ERROR));

            return new MockResponse('{"ok":true}');
        });

        (new TelegramNotifier($httpClient, $this->recordingLogger(), '123:ABC', '555'))->notify('Привет');

        self::assertSame(1, $requestCount);
    }

    /**
     * Без токена или чата уведомитель выключен: в сеть не ходит, пишет в журнал.
     *
     * @return void
     */
    public function testWithoutTokenSendsNothing(): void
    {
        $requestCount = 0;
        $httpClient = new MockHttpClient(function () use (&$requestCount): MockResponse {
            ++$requestCount;

            return new MockResponse('{}');
        });
        $logger = $this->recordingLogger();

        (new TelegramNotifier($httpClient, $logger, '', ''))->notify('Привет');

        self::assertSame(0, $requestCount);
        self::assertCount(1, $logger->records);
    }

    /**
     * Сбой Telegram не роняет обработку, а в журнал не попадает токен.
     *
     * @return void
     */
    public function testTelegramFailureIsSwallowedAndTokenNotLogged(): void
    {
        $logger = $this->recordingLogger();
        $notifier = new TelegramNotifier(new MockHttpClient(new MockResponse('', ['http_code' => 500])), $logger, '123:SECRET', '555');

        $notifier->notify('Привет');

        self::assertNotSame([], $logger->records);
        self::assertStringNotContainsString('SECRET', json_encode($logger->records, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * Журнал, запоминающий записи.
     *
     * @return AbstractLogger&object{records: list<array{string, string}>}
     */
    private function recordingLogger(): AbstractLogger
    {
        return new class extends AbstractLogger {
            /** @var list<array{string, string}> */
            public array $records = [];

            /**
             * Запоминает запись.
             *
             * @param mixed $level Уровень
             * @param string|\Stringable $message Сообщение
             * @param array<array-key, mixed> $context Контекст
             * @return void
             */
            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [is_string($level) ? $level : '', (string) $message];
            }
        };
    }
}
