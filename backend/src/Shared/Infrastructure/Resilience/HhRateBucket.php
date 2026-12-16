<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resilience;

use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Токен-бакет обращений к hh.ru: 30 запросов в минуту на каждую область (TZ 8.3.6).
 *
 * Состояние хранится в общем кэше (Redis), поэтому лимит общий для всех процессов поиска.
 * Не блокирует вызывающего: сообщает, можно ли идти сейчас и сколько ждать,
 * а паузу выдерживает получатель.
 */
final class HhRateBucket
{
    /**
     * @param RateLimiterFactory $hhRequestsLimiter Фабрика токен-бакета из конфигурации rate_limiter.hh_requests
     */
    public function __construct(private readonly RateLimiterFactory $hhRequestsLimiter)
    {
    }

    /**
     * Пытается взять один токен в указанной области.
     *
     * @param string $scope Область лимита: "search", "details" и т.п.; у каждой свой бакет
     * @return RateDecision Разрешение либо отказ с временем ожидания
     */
    public function tryAcquire(string $scope): RateDecision
    {
        $limit = $this->hhRequestsLimiter->create($scope)->consume(1);
        if ($limit->isAccepted()) {
            return new RateDecision(true, 0);
        }

        // Округляем вверх по микросекундам, иначе целые секунды дают лишнюю секунду ожидания.
        $secondsToWait = max(1, (int) ceil((float) $limit->getRetryAfter()->format('U.u') - microtime(true)));

        return new RateDecision(false, $secondsToWait);
    }
}
