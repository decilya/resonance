<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Letter\Application\LlmProviderInterface;
use App\Module\Letter\Application\LlmRequest;
use App\Module\Letter\Application\LlmResponse;
use Throwable;

/**
 * Источник модели для тестов, который всегда падает заданным исключением (например, «предел расходов исчерпан»).
 */
final class ThrowingLlmProvider implements LlmProviderInterface
{
    /**
     * @param Throwable $failure Что бросать при любом обращении
     */
    public function __construct(private readonly Throwable $failure)
    {
    }

    /**
     * Имя источника.
     *
     * @return string Имя
     */
    #[\Override]
    public function name(): string
    {
        return 'throwing';
    }

    /**
     * Поддерживает любую модель.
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
     * Бросает заданное исключение.
     *
     * @param LlmRequest $request Запрос
     * @return LlmResponse Не возвращается
     * @throws Throwable Всегда
     */
    #[\Override]
    public function complete(LlmRequest $request): LlmResponse
    {
        throw $this->failure;
    }
}
