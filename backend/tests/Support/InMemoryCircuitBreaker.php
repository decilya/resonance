<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Shared\Domain\CircuitBreakerInterface;

/**
 * Предохранитель для тестов: источники закрываются вручную, отказы и успехи записываются.
 */
final class InMemoryCircuitBreaker implements CircuitBreakerInterface
{
    /** @var array<string, int> Число записанных отказов по источникам */
    public array $failures = [];

    /** @var array<string, int> Число записанных успехов по источникам */
    public array $successes = [];

    /** @var list<string> Источники, закрытые вручную */
    public array $openServices = [];

    /**
     * Разрешены ли обращения к источнику.
     *
     * @param string $service Имя источника
     * @return bool false, если источник закрыт вручную
     */
    #[\Override]
    public function allows(string $service): bool
    {
        return !in_array($service, $this->openServices, true);
    }

    /**
     * Записывает успех.
     *
     * @param string $service Имя источника
     * @return void
     */
    #[\Override]
    public function recordSuccess(string $service): void
    {
        $this->successes[$service] = ($this->successes[$service] ?? 0) + 1;
    }

    /**
     * Записывает отказ.
     *
     * @param string $service Имя источника
     * @return void
     */
    #[\Override]
    public function recordFailure(string $service): void
    {
        $this->failures[$service] = ($this->failures[$service] ?? 0) + 1;
    }

    /**
     * Закрыт ли источник вручную.
     *
     * @param string $service Имя источника
     * @return bool true, если закрыт
     */
    #[\Override]
    public function isOpen(string $service): bool
    {
        return in_array($service, $this->openServices, true);
    }
}
