<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

use App\Shared\Domain\CircuitBreakerInterface;

/**
 * Список источников языковых моделей с состоянием предохранителя (GET /llm/providers). Сеть не трогает:
 * «недоступен» означает, что недавняя серия отказов закрыла источник, а не что его проверили сейчас.
 */
final class ListLlmProvidersQueryHandler
{
    /**
     * @param LlmProviderInterface $localProvider Основной (локальный) источник
     * @param list<LlmProviderInterface> $paidProviders Платные запасные источники в порядке обращения
     * @param CircuitBreakerInterface $circuitBreaker Предохранитель источников моделей
     */
    public function __construct(
        private readonly LlmProviderInterface $localProvider,
        private readonly array $paidProviders,
        private readonly CircuitBreakerInterface $circuitBreaker,
    ) {
    }

    /**
     * Перечисляет источники: сначала локальный, затем платные.
     *
     * @return list<LlmProviderStatus> Источники и их состояние
     */
    public function listProviders(): array
    {
        $statuses = [new LlmProviderStatus($this->localProvider->name(), false, $this->circuitBreaker->isOpen($this->localProvider->name()))];
        foreach ($this->paidProviders as $paidProvider) {
            $statuses[] = new LlmProviderStatus($paidProvider->name(), true, $this->circuitBreaker->isOpen($paidProvider->name()));
        }

        return $statuses;
    }
}
