<?php

declare(strict_types=1);

namespace App\Module\Letter\Infrastructure\Llm;

use App\Module\Letter\Application\LlmProviderInterface;
use App\Module\Letter\Application\LlmRequest;
use App\Module\Letter\Application\LlmResponse;
use App\Module\Letter\Application\LlmSpendLimitReachedException;
use App\Module\Letter\Application\LlmUnavailableException;
use App\Module\Letter\Application\MonthlySpendGuardInterface;
use App\Shared\Domain\CircuitBreakerInterface;
use Psr\Log\LoggerInterface;

/**
 * Цепочка источников моделей: сначала локальная, при её недоступности — платные по порядку,
 * но только пока месячный ограничитель расходов это разрешает (TZ 12).
 *
 * Каждый источник защищён предохранителем: после череды отказов к нему перестают обращаться
 * на время, затем пускают одну пробу.
 */
final class FallbackLlmProvider implements LlmProviderInterface
{
    /**
     * @param LlmProviderInterface $localProvider Локальная модель (бесплатная), пробуется первой
     * @param list<LlmProviderInterface> $paidProviders Платные запасные источники в порядке обращения
     * @param MonthlySpendGuardInterface $spendGuard Месячный ограничитель расходов
     * @param CircuitBreakerInterface $circuitBreaker Предохранитель источников
     * @param LoggerInterface $logger Журнал переключений
     */
    public function __construct(
        private readonly LlmProviderInterface $localProvider,
        private readonly array $paidProviders,
        private readonly MonthlySpendGuardInterface $spendGuard,
        private readonly CircuitBreakerInterface $circuitBreaker,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Имя цепочки.
     *
     * @return string "fallback"
     */
    #[\Override]
    public function name(): string
    {
        return 'fallback';
    }

    /**
     * Цепочка принимает любую модель: каждый источник сам выбирает, что запускать.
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
     * Получает ответ у первого доступного источника.
     *
     * @param LlmRequest $request Запрос
     * @return LlmResponse Ответ первого ответившего источника
     * @throws LlmSpendLimitReachedException Если платные источники закрыты месячным ограничителем
     * @throws LlmUnavailableException Если недоступны все источники
     */
    #[\Override]
    public function complete(LlmRequest $request): LlmResponse
    {
        $localResponse = $this->tryProvider($this->localProvider, $request);
        if ($localResponse !== null) {
            return $localResponse;
        }

        $skippedByBudget = false;
        foreach ($this->paidProviders as $paidProvider) {
            if (!$this->circuitBreaker->allows($paidProvider->name())) {
                continue;
            }
            // Резерв занимается до вызова одной неделимой операцией: два параллельных письма не проскочат предел вместе.
            $reservation = $this->spendGuard->reserve($paidProvider->name());
            if (!$reservation->granted) {
                $skippedByBudget = true;
                continue;
            }

            $paidResponse = $this->tryProvider($paidProvider, $request);
            if ($paidResponse === null) {
                $this->spendGuard->release($reservation);
                continue;
            }
            $this->spendGuard->settle($paidProvider->name(), $reservation, $paidResponse->tokensUsed);
            $this->logger->warning('Письмо написано запасным источником', ['provider' => $paidProvider->name()]);

            return $paidResponse;
        }

        throw $skippedByBudget
            ? new LlmSpendLimitReachedException('Платные модели закрыты месячным ограничителем расходов')
            : new LlmUnavailableException('Все источники языковых моделей недоступны');
    }

    /**
     * Пробует один источник с учётом предохранителя.
     *
     * @param LlmProviderInterface $provider Источник
     * @param LlmRequest $request Запрос
     * @return LlmResponse|null Ответ; null, если предохранитель закрыт или источник не ответил.
     *                          Здесь null — осмысленное «не ответил, пробуем следующего», наружу он не уходит
     */
    private function tryProvider(LlmProviderInterface $provider, LlmRequest $request): ?LlmResponse
    {
        if (!$this->circuitBreaker->allows($provider->name())) {
            return null;
        }

        try {
            $response = $provider->complete($request);
        } catch (LlmUnavailableException $failure) {
            $this->circuitBreaker->recordFailure($provider->name());
            $this->logger->warning('Источник модели недоступен', ['provider' => $provider->name(), 'exception' => $failure]);

            return null;
        }
        $this->circuitBreaker->recordSuccess($provider->name());

        return $response;
    }
}
