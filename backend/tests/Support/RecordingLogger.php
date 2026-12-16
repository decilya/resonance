<?php

declare(strict_types=1);

namespace Tests\Support;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Журнал для тестов: запоминает уровень и текст каждой записи.
 */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{string, string}> Записи: уровень и сообщение */
    public array $records = [];

    /**
     * Запоминает запись.
     *
     * @param mixed $level Уровень
     * @param string|Stringable $message Сообщение
     * @param array<array-key, mixed> $context Контекст (не сохраняется)
     * @return void
     */
    #[\Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = [is_string($level) ? $level : '', (string) $message];
    }
}
