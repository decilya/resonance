<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Letter\Infrastructure;

use App\Module\Letter\Application\LlmRequest;
use App\Module\Letter\Application\LlmSpendLimitReachedException;
use App\Module\Letter\Application\LlmUnavailableException;
use App\Module\Letter\Infrastructure\Llm\FallbackLlmProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Tests\Support\FakeLlmProvider;
use Tests\Support\InMemoryCircuitBreaker;
use Tests\Support\InMemorySpendGuard;

/**
 * Тесты цепочки запасных источников (TZ 12): локальная модель, затем платные в пределах месячного бюджета.
 */
final class FallbackLlmProviderTest extends TestCase
{
    private InMemoryCircuitBreaker $breaker;

    private InMemorySpendGuard $spendGuard;

    /**
     * Готовит предохранитель и ограничитель расходов.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->breaker = new InMemoryCircuitBreaker();
        $this->spendGuard = new InMemorySpendGuard(1000);
    }

    /**
     * Пока локальная модель жива, платные источники не вызываются и ничего не тратится.
     *
     * @return void
     */
    public function testLocalModelIsUsedFirstAndPaidNotTouched(): void
    {
        $local = new FakeLlmProvider('ollama', ['локальное письмо']);
        $paid = new FakeLlmProvider('deepseek', ['платное письмо']);

        $response = $this->createFallback($local, [$paid])->complete($this->request());

        self::assertSame('локальное письмо', $response->text);
        self::assertSame([], $paid->receivedRequests);
        self::assertSame(0, $this->spendGuard->spent);
        self::assertSame(1, $this->breaker->successes['ollama']);
    }

    /**
     * Локальная модель недоступна — подхватывает платный источник, расходы учитываются, отказ записан.
     *
     * @return void
     */
    public function testFallsBackToPaidWhenLocalUnavailable(): void
    {
        $local = new FakeLlmProvider('ollama', ['x'], available: false);
        $paid = new FakeLlmProvider('deepseek', ['платное письмо']);

        $response = $this->createFallback($local, [$paid])->complete($this->request());

        self::assertSame('платное письмо', $response->text);
        self::assertSame('deepseek', $response->providerName);
        self::assertSame(100, $this->spendGuard->lastSettledTokens);
        self::assertSame(1, $this->breaker->failures['ollama']);
    }

    /**
     * Источник с закрытым предохранителем пропускается без обращения к нему.
     *
     * @return void
     */
    public function testOpenCircuitSkipsProvider(): void
    {
        $local = new FakeLlmProvider('ollama', ['локальное']);
        $paid = new FakeLlmProvider('deepseek', ['платное']);
        $this->breaker->openServices = ['ollama'];

        $response = $this->createFallback($local, [$paid])->complete($this->request());

        self::assertSame('платное', $response->text);
        self::assertSame([], $local->receivedRequests);
    }

    /**
     * Месячный бюджет исчерпан: платные не вызываются, исключение отличается от обычной недоступности.
     *
     * @return void
     */
    public function testExhaustedBudgetBlocksPaidProviders(): void
    {
        $local = new FakeLlmProvider('ollama', ['x'], available: false);
        $paid = new FakeLlmProvider('deepseek', ['платное']);
        $this->spendGuard->spent = 1000;

        try {
            $this->createFallback($local, [$paid])->complete($this->request());
            self::fail('Ожидалось LlmSpendLimitReachedException');
        } catch (LlmSpendLimitReachedException) {
            self::assertSame([], $paid->receivedRequests);
        }
    }

    /**
     * Платный источник не ответил: резерв бюджета возвращается, расход не записывается.
     *
     * @return void
     */
    public function testFailedPaidCallReleasesReservation(): void
    {
        $local = new FakeLlmProvider('ollama', ['x'], available: false);
        $paid = new FakeLlmProvider('deepseek', ['x'], available: false);

        try {
            $this->createFallback($local, [$paid])->complete($this->request());
        } catch (LlmUnavailableException) {
            // Ожидаемо: недоступны все источники.
        }

        self::assertSame(1, $this->spendGuard->releasedCount);
        self::assertSame(0, $this->spendGuard->spent);
    }

    /**
     * Недоступны все источники — обычное исключение недоступности (временная неудача).
     *
     * @return void
     */
    public function testAllUnavailableThrowsUnavailable(): void
    {
        $local = new FakeLlmProvider('ollama', ['x'], available: false);
        $paid = new FakeLlmProvider('deepseek', ['x'], available: false);

        $this->expectException(LlmUnavailableException::class);

        $this->createFallback($local, [$paid])->complete($this->request());
    }

    /**
     * Собирает цепочку из локального и платных источников.
     *
     * @param FakeLlmProvider $local Локальная модель
     * @param list<FakeLlmProvider> $paid Платные источники по порядку
     * @return FallbackLlmProvider Цепочка для проверки
     */
    private function createFallback(FakeLlmProvider $local, array $paid): FallbackLlmProvider
    {
        return new FallbackLlmProvider($local, $paid, $this->spendGuard, $this->breaker, new NullLogger());
    }

    /**
     * Запрос для проверки.
     *
     * @return LlmRequest Запрос письма
     */
    private function request(): LlmRequest
    {
        return new LlmRequest('qwen2.5:14b-instruct-q4_K_M', 'система', 'пользователь', 120);
    }
}
