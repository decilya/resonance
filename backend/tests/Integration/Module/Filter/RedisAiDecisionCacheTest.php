<?php

declare(strict_types=1);

namespace Tests\Integration\Module\Filter;

use App\Module\Filter\Application\AiDecision;
use App\Module\Filter\Infrastructure\RedisAiDecisionCache;
use App\Shared\Infrastructure\Redis\RedisConnectionFactory;
use PHPUnit\Framework\TestCase;
use Redis;

/**
 * Кэш решений модели против настоящего Redis: повторный запрос не считает заново, срок хранения — сутки,
 * ключ зависит от правил и вакансии.
 */
final class RedisAiDecisionCacheTest extends TestCase
{
    private Redis $redis;

    private string $keyPrefix;

    /**
     * Подключается к Redis и берёт уникальный префикс ключей.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $redisUrl = $_SERVER['REDIS_URL'] ?? null;
        self::assertIsString($redisUrl);
        $this->redis = (new RedisConnectionFactory())->connect($redisUrl);
        $this->keyPrefix = 'test-ai-' . bin2hex(random_bytes(4)) . ':';
    }

    /**
     * Убирает ключи теста.
     *
     * @return void
     */
    #[\Override]
    protected function tearDown(): void
    {
        $keys = $this->redis->keys($this->keyPrefix . '*');
        foreach (is_array($keys) ? $keys : [] as $key) {
            $this->redis->del($key);
        }
    }

    /**
     * Второй запрос берёт решение из Redis (расчёт не вызывается), срок хранения около суток; другие правила считаются заново.
     *
     * @return void
     */
    public function testSecondRequestIsServedFromRedisWithDailyTtl(): void
    {
        $cache = new RedisAiDecisionCache($this->redis, $this->keyPrefix);
        $calls = 0;
        $evaluate = function () use (&$calls): AiDecision {
            ++$calls;

            return new AiDecision(true, 85, 'подходит: удалёнка');
        };

        $first = $cache->remember('vacancy-1', 'правила A', $evaluate);
        $second = $cache->remember('vacancy-1', 'правила A', $evaluate);
        $cache->remember('vacancy-1', 'правила B', $evaluate);

        self::assertSame(2, $calls);
        self::assertSame([true, 85, 'подходит: удалёнка'], [$second->match, $second->score, $second->reason]);
        self::assertSame($first->reason, $second->reason);
        $keys = $this->redis->keys($this->keyPrefix . '*');
        self::assertIsArray($keys);
        self::assertCount(2, $keys);
        $ttl = $this->redis->ttl($keys[0]);
        self::assertGreaterThan(86000, $ttl);
        self::assertLessThanOrEqual(86400, $ttl);
    }

    /**
     * Сбой расчёта пробрасывается и ничего не сохраняет.
     *
     * @return void
     */
    public function testFailedEvaluationStoresNothing(): void
    {
        $cache = new RedisAiDecisionCache($this->redis, $this->keyPrefix);

        try {
            $cache->remember('vacancy-2', 'правила', $this->failingEvaluation(...));
            self::fail('Ожидалось исключение');
        } catch (\RuntimeException) {
            self::assertSame([], $this->redis->keys($this->keyPrefix . '*'));
        }
    }

    /**
     * Расчёт, который падает, как упала бы недоступная модель.
     *
     * @return AiDecision Не возвращается
     * @throws \RuntimeException Всегда
     */
    private function failingEvaluation(): AiDecision
    {
        throw new \RuntimeException('модель упала');
    }
}
