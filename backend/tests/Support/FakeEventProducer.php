<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Shared\Domain\EventProducerInterface;
use App\Shared\Domain\EventPublishFailedException;

/**
 * Продюсер событий для тестов: запоминает отправленное или имитирует отказ брокера.
 */
final class FakeEventProducer implements EventProducerInterface
{
    /** @var list<array{topic: string, key: string, body: string, headers: array<string, string>}> */
    public array $sentMessages = [];

    /**
     * @param bool $brokerAvailable false — каждая отправка завершается исключением
     */
    public function __construct(private readonly bool $brokerAvailable = true)
    {
    }

    /**
     * Запоминает сообщение либо имитирует недоступность брокера.
     *
     * @param string $topic Топик
     * @param string $key Ключ сообщения
     * @param string $body Тело сообщения
     * @param array<string, string> $headers Заголовки
     * @return void
     * @throws EventPublishFailedException Если брокер «недоступен»
     */
    #[\Override]
    public function send(string $topic, string $key, string $body, array $headers): void
    {
        if (!$this->brokerAvailable) {
            throw new EventPublishFailedException('брокер недоступен');
        }
        $this->sentMessages[] = ['topic' => $topic, 'key' => $key, 'body' => $body, 'headers' => $headers];
    }
}
