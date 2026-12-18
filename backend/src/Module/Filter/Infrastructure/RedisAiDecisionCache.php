<?php

declare(strict_types=1);

namespace App\Module\Filter\Infrastructure;

use App\Module\Filter\Application\AiDecision;
use App\Module\Filter\Application\AiDecisionCacheInterface;
use Redis;

/**
 * Решения модели в Redis на сутки. Ключ — вакансия и хеш текста правил: смена правил даёт новый ключ.
 */
final class RedisAiDecisionCache implements AiDecisionCacheInterface
{
    /** Срок хранения решения: сутки (TZ 8.5.6). */
    private const TTL_SECONDS = 86400;

    /**
     * @param Redis $redis Подключение к Redis
     * @param string $keyPrefix Префикс ключей
     */
    public function __construct(
        private readonly Redis $redis,
        private readonly string $keyPrefix = 'ai-decision:',
    ) {
    }

    /**
     * Возвращает сохранённое решение либо считает и сохраняет.
     *
     * @param string $vacancyId UUID вакансии
     * @param string $rulesPrompt Текст правил владельца
     * @param callable(): AiDecision $evaluate Расчёт решения
     * @return AiDecision Решение
     */
    #[\Override]
    public function remember(string $vacancyId, string $rulesPrompt, callable $evaluate): AiDecision
    {
        $key = $this->keyPrefix . $vacancyId . ':' . hash('sha256', $rulesPrompt);
        $stored = $this->redis->get($key);
        if (is_string($stored)) {
            /** @var array{match: bool, score: int, reason: string} $fields */
            $fields = json_decode($stored, true, 4, JSON_THROW_ON_ERROR);

            return new AiDecision($fields['match'], $fields['score'], $fields['reason']);
        }

        $decision = $evaluate();
        $this->redis->setex($key, self::TTL_SECONDS, json_encode(['match' => $decision->match, 'score' => $decision->score, 'reason' => $decision->reason], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return $decision;
    }
}
