<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Sidecar;

/**
 * Ответ браузерного процесса: либо получен JSON, либо процесс недоступен (с причиной для журнала и владельца).
 */
final class SidecarReply
{
    /**
     * @param bool $reached true, если процесс ответил разбираемым JSON
     * @param array<array-key, mixed> $body Тело ответа; пусто, если процесс недоступен
     * @param string $unreachableReason Причина недоступности; пусто, если процесс ответил
     */
    private function __construct(
        public readonly bool $reached,
        public readonly array $body,
        public readonly string $unreachableReason,
    ) {
    }

    /**
     * Процесс ответил.
     *
     * @param array<array-key, mixed> $body Тело ответа
     * @return self Ответ
     */
    public static function answered(array $body): self
    {
        return new self(true, $body, '');
    }

    /**
     * Процесс недоступен.
     *
     * @param string $reason Причина
     * @return self Ответ «недоступен»
     */
    public static function unreachable(string $reason): self
    {
        return new self(false, [], $reason);
    }
}
