<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Letter\Application\LlmProviderInterface;
use App\Module\Letter\Application\LlmRequest;
use App\Module\Letter\Application\LlmResponse;
use App\Module\Letter\Application\LlmUnavailableException;

/**
 * Языковая модель для тестов: отдаёт заготовленные ответы по очереди или имитирует недоступность.
 */
final class FakeLlmProvider implements LlmProviderInterface
{
    /** @var list<LlmRequest> Полученные запросы */
    public array $receivedRequests = [];

    /**
     * @param string $providerName Имя источника
     * @param list<string> $answers Ответы модели по очереди; последний повторяется, если очередь кончилась
     * @param bool $available false — каждый вызов бросает LlmUnavailableException
     */
    public function __construct(
        private readonly string $providerName,
        private array $answers,
        private readonly bool $available = true,
    ) {
    }

    /**
     * Имя источника.
     *
     * @return string Имя
     */
    #[\Override]
    public function name(): string
    {
        return $this->providerName;
    }

    /**
     * Принимает любые модели.
     *
     * @param string $model Имя модели
     * @return bool Всегда true
     */
    #[\Override]
    public function supports(string $model): bool
    {
        return true;
    }

    /**
     * Запоминает запрос и отдаёт следующий ответ.
     *
     * @param LlmRequest $request Запрос
     * @return LlmResponse Ответ
     * @throws LlmUnavailableException Если источник «недоступен»
     */
    #[\Override]
    public function complete(LlmRequest $request): LlmResponse
    {
        $this->receivedRequests[] = $request;
        if (!$this->available) {
            throw new LlmUnavailableException($this->providerName . ' недоступен');
        }
        $answer = reset($this->answers);
        $answer = $answer === false ? '' : $answer;
        if (count($this->answers) > 1) {
            array_shift($this->answers);
        }

        return new LlmResponse($answer, 100, $this->providerName);
    }
}
