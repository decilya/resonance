<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\Infrastructure\Logging;

use App\Shared\Application\Correlation\CorrelationContext;
use App\Shared\Infrastructure\Logging\CorrelationLogger;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use RuntimeException;
use Tests\Support\FixedClock;

/**
 * Тесты журнала со сквозным номером цепочки.
 *
 * Проверяют форму JSON-строки и главное требование приёмки 8.1.4:
 * код из сообщения hh.ru и другие секреты не попадают в журнал.
 */
final class CorrelationLoggerTest extends TestCase
{
    private string $logFile;

    private CorrelationContext $correlation;

    private CorrelationLogger $logger;

    /**
     * Готовит временный файл журнала и логгер с зафиксированным временем.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $logFile = tempnam(sys_get_temp_dir(), 'resonance-log-');
        self::assertIsString($logFile);
        $this->logFile = $logFile;
        $this->correlation = new CorrelationContext();
        $this->logger = new CorrelationLogger(
            $this->correlation,
            new FixedClock(new DateTimeImmutable('2026-12-16T10:00:00+00:00')),
            $this->logFile,
        );
    }

    /**
     * Удаляет временный файл журнала.
     *
     * @return void
     */
    #[\Override]
    protected function tearDown(): void
    {
        unlink($this->logFile);
    }

    /**
     * Каждая запись — одна JSON-строка со сквозным номером, уровнем, временем и сообщением.
     *
     * @return void
     */
    public function testWritesJsonLineWithCorrelationId(): void
    {
        $this->logger->info('Вакансия найдена', ['hhVacancyId' => '123']);

        $entry = $this->readSingleEntry();
        self::assertSame($this->correlation->current(), $entry['correlationId']);
        self::assertSame(LogLevel::INFO, $entry['level']);
        self::assertSame('Вакансия найдена', $entry['message']);
        self::assertSame('2026-12-16T10:00:00+00:00', $entry['time']);
        self::assertSame(['hhVacancyId' => '123'], $entry['context']);
    }

    /**
     * Код подтверждения и прочие секреты заменяются маской, в том числе во вложенных массивах.
     *
     * @return void
     */
    public function testSecretsAreMaskedInContext(): void
    {
        $this->logger->warning('Вход в hh.ru', [
            'code' => '482913',
            'request' => ['storageStateJson' => '{"cookies":"secret-cookie"}', 'contact' => '+79990000000'],
        ]);

        $rawLine = (string) file_get_contents($this->logFile);
        self::assertStringNotContainsString('482913', $rawLine);
        self::assertStringNotContainsString('secret-cookie', $rawLine);
        self::assertStringContainsString('+79990000000', $rawLine);
    }

    /**
     * Исключение в контексте превращается в класс и сообщение, а не в пустой объект.
     *
     * @return void
     */
    public function testThrowableIsSerializedToClassAndMessage(): void
    {
        $this->logger->error('Сбой отправки', ['exception' => new RuntimeException('сеть недоступна')]);

        $entry = $this->readSingleEntry();
        self::assertSame(
            ['exception' => ['class' => RuntimeException::class, 'message' => 'сеть недоступна']],
            $entry['context'],
        );
    }

    /**
     * Маска узкая: codeWord и statusCode нужны при разборе и не скрываются, а accessToken и dbPassword скрываются.
     *
     * @return void
     */
    public function testMaskIsNarrow(): void
    {
        $this->logger->info('Проверка', ['codeWord' => 'Радуга', 'statusCode' => 429, 'accessToken' => 'abc', 'dbPassword' => 'pw']);

        $entry = $this->readSingleEntry();
        self::assertSame(['codeWord' => 'Радуга', 'statusCode' => 429, 'accessToken' => '***', 'dbPassword' => '***'], $entry['context']);
    }

    /**
     * Токен в тексте исключения (адрес Telegram, Bearer, параметр адреса, пароль в адресе) вычищается.
     *
     * @return void
     */
    public function testSecretsInExceptionMessageAreScrubbed(): void
    {
        $failure = new RuntimeException('POST https://api.telegram.org/bot123456:SECRET-token_1/sendMessage failed; Authorization: Bearer abc.def; https://u:p4ss@host/x?api_key=KEY123&a=1');

        $this->logger->error('Сбой', ['exception' => $failure]);

        $rawLine = (string) file_get_contents($this->logFile);
        foreach (['SECRET-token_1', 'abc.def', 'p4ss', 'KEY123'] as $secret) {
            self::assertStringNotContainsString($secret, $rawLine);
        }
        self::assertStringContainsString('/bot***/sendMessage', $rawLine);
    }

    /**
     * Читает единственную запись журнала как массив.
     *
     * @return array{time: string, level: string, correlationId: string, message: string, context: array<array-key, mixed>} Разобранная JSON-запись
     */
    private function readSingleEntry(): array
    {
        $lines = file($this->logFile, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);
        self::assertCount(1, $lines);

        /** @var array{time: string, level: string, correlationId: string, message: string, context: array<array-key, mixed>} $entry */
        $entry = json_decode($lines[0], true, 512, JSON_THROW_ON_ERROR);

        return $entry;
    }
}
