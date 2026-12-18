<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Logging;

use App\Shared\Application\Correlation\CorrelationContext;
use App\Shared\Domain\ClockInterface;
use Psr\Log\AbstractLogger;
use Stringable;
use Throwable;

/**
 * Журнал в формате «одна JSON-строка на запись» со сквозным номером цепочки.
 *
 * Скрывает секреты (TZ 8.1.4): значения по секретным ключам контекста (код из сообщения hh.ru, cookies,
 * токены) заменяются маской, а в тексте сообщений и исключений вычищаются известные шаблоны секретов
 * (токен бота в адресе, Bearer, пароль в адресе). Секрет, вклеенный в произвольный текст, найти нельзя,
 * поэтому секреты по-прежнему нужно передавать только через контекст.
 */
final class CorrelationLogger extends AbstractLogger
{
    /** Чем заменяется значение секретного поля. */
    private const string MASK = '***';

    /** Имена ключей контекста целиком (без учёта регистра), значения которых всегда секретны. */
    private const array SENSITIVE_KEYS = ['code', 'password', 'passwd', 'secret', 'token', 'cookie', 'cookies', 'authorization', 'apikey', 'api_key', 'storagestate', 'storagestatejson', 'loginstate'];

    /** Окончания имён ключей, по которым значение секретно: accessToken, botToken, clientSecret, dbPassword. */
    private const array SENSITIVE_KEY_SUFFIXES = ['token', 'secret', 'password'];

    /**
     * @param CorrelationContext $correlation Источник сквозного номера
     * @param ClockInterface $clock Часы для метки времени
     * @param string $logTarget Куда писать: путь к файлу или php://stderr
     * @param TextScrubber $scrubber Очистка текста от секретов
     */
    public function __construct(
        private readonly CorrelationContext $correlation,
        private readonly ClockInterface $clock,
        private readonly string $logTarget,
        private readonly TextScrubber $scrubber = new TextScrubber(),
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
    #[\Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $entry = [
            'time' => $this->clock->now()->format(DATE_ATOM),
            'level' => is_string($level) ? $level : 'unknown',
            'correlationId' => $this->correlation->current(),
            'message' => $this->scrubber->scrub((string) $message),
            'context' => $this->sanitize($context),
        ];

        // Для файла берём эксклюзивную блокировку: несколько процессов не должны рвать JSON-строки друг друга.
        // Потоки php:// блокировок не поддерживают, но запись одной короткой строки в stderr атомарна сама по себе.
        $writeFlags = str_starts_with($this->logTarget, 'php://') ? FILE_APPEND : FILE_APPEND | LOCK_EX;
        file_put_contents(
            $this->logTarget,
            (string) json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n",
            $writeFlags,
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
                $safeContext[$key] = ['class' => $value::class, 'message' => $this->scrubber->scrub($value->getMessage())];
            } elseif (is_string($value)) {
                $safeContext[$key] = $this->scrubber->scrub($value);
            } elseif (is_array($value)) {
                $safeContext[$key] = $this->sanitize($value);
            } else {
                $safeContext[$key] = $value;
            }
        }

        return $safeContext;
    }

    /**
     * Проверяет, секретно ли значение под этим ключом: точное имя из списка или секретное окончание.
     * Имена вроде codeWord и statusCode секретными не считаются — они нужны при разборе происшествий.
     *
     * @param string $key Имя ключа контекста
     * @return bool true, если значение под этим ключом нужно скрыть
     */
    private function isSensitiveKey(string $key): bool
    {
        $normalizedKey = strtolower($key);
        if (in_array($normalizedKey, self::SENSITIVE_KEYS, true)) {
            return true;
        }
        foreach (self::SENSITIVE_KEY_SUFFIXES as $suffix) {
            if (str_ends_with($normalizedKey, $suffix)) {
                return true;
            }
        }

        return false;
    }
}
