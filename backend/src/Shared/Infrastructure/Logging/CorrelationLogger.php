<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Logging;

use App\Shared\Domain\ClockInterface;
use Psr\Log\AbstractLogger;
use Stringable;
use Throwable;

/**
 * Журнал в формате «одна JSON-строка на запись» со сквозным номером цепочки.
 *
 * Скрывает секреты: значения по чувствительным ключам контекста (код из сообщения hh.ru,
 * cookies, токены) заменяются маской, чтобы они не попадали в журнал (TZ 8.1.4).
 * Сами сообщения проверить на секреты нельзя, поэтому секреты передаются
 * только через контекст, а не вклеиваются в текст сообщения.
 */
final class CorrelationLogger extends AbstractLogger
{
    /** Чем заменяется значение секретного поля. */
    private const MASK = '***';

    /** Фрагменты имён ключей контекста, значения которых считаются секретными (без учёта регистра). */
    private const SENSITIVE_KEY_FRAGMENTS = ['code', 'password', 'token', 'secret', 'cookie', 'storagestate', 'authorization'];

    /**
     * @param CorrelationContext $correlation Источник сквозного номера
     * @param ClockInterface $clock Часы для метки времени
     * @param string $logTarget Куда писать: путь к файлу или php://stderr
     */
    public function __construct(
        private readonly CorrelationContext $correlation,
        private readonly ClockInterface $clock,
        private readonly string $logTarget,
    ) {
    }

    /**
     * Записывает одну JSON-строку журнала.
     *
     * @param mixed $level Уровень PSR-3 (info, error ...)
     * @param string|Stringable $message Текст сообщения
     * @param array<array-key, mixed> $context Контекст записи; секретные значения будут замаскированы
     * @return void
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $entry = [
            'time' => $this->clock->now()->format(DATE_ATOM),
            'level' => is_string($level) ? $level : 'unknown',
            'correlationId' => $this->correlation->current(),
            'message' => (string) $message,
            'context' => $this->sanitize($context),
        ];

        file_put_contents(
            $this->logTarget,
            json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n",
            FILE_APPEND,
        );
    }

    /**
     * Готовит контекст к записи: маскирует секреты и превращает исключения в класс и сообщение.
     *
     * @param array<array-key, mixed> $context Исходный контекст
     * @return array<array-key, mixed> Безопасный для записи контекст
     */
    private function sanitize(array $context): array
    {
        $safeContext = [];
        foreach ($context as $key => $value) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                $safeContext[$key] = self::MASK;
            } elseif ($value instanceof Throwable) {
                $safeContext[$key] = ['class' => $value::class, 'message' => $value->getMessage()];
            } elseif (is_array($value)) {
                $safeContext[$key] = $this->sanitize($value);
            } else {
                $safeContext[$key] = $value;
            }
        }

        return $safeContext;
    }

    /**
     * Проверяет, содержит ли имя ключа признак секрета.
     *
     * @param string $key Имя ключа контекста
     * @return bool true, если значение под этим ключом нужно скрыть
     */
    private function isSensitiveKey(string $key): bool
    {
        $normalizedKey = strtolower($key);
        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (str_contains($normalizedKey, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
