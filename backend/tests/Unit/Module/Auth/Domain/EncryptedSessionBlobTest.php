<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Auth\Domain;

use App\Module\Auth\Domain\EncryptedSessionBlob;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Тесты для Value Object EncryptedSessionBlob.
 *
 * Проверяет, что blob корректно хранит зашифрованные данные, nonce и версию ключа,
 * а также отклоняет невалидные входные данные (пустой шифртекст, неверная длина nonce,
 * нулевая версия ключа).
 *
 * Эти тесты пишутся ДО реализации класса (TDD Red-Green-Refactor).
 */
final class EncryptedSessionBlobTest extends TestCase
{
    /**
     * Проверяет, что валидный blob сохраняет все значения без изменений.
     *
     * @return void
     */
    public function testValidBlobKeepsValues(): void
    {
        // Arrange: создаём blob с тестовыми данными (32 байта шифртекста, 24 байта nonce, версия 1)
        $blob = new EncryptedSessionBlob(str_repeat('c', 32), str_repeat('n', 24), 1);

        // Assert: все поля сохранены корректно
        self::assertSame(32, strlen($blob->ciphertext));
        self::assertSame(24, strlen($blob->nonce));
        self::assertSame(1, $blob->keyVersion);
    }

    /**
     * Проверяет, что пустой шифртекст отклоняется с исключением.
     *
     * @return void
     */
    public function testEmptyCiphertextRejected(): void
    {
        // Assert: ожидаем исключение при попытке создать blob с пустым шифртекстом
        $this->expectException(InvalidArgumentException::class);
        new EncryptedSessionBlob('', str_repeat('n', 24), 1);
    }

    /**
     * Проверяет, что nonce неверной длины отклоняется.
     *
     * @param string $nonce Тестовый nonce неверной длины
     * @return void
     *
     * @dataProvider badNonce
     */
    #[DataProvider('badNonce')]
    public function testWrongNonceLengthRejected(string $nonce): void
    {
        // Assert: ожидаем исключение при неверной длине nonce
        $this->expectException(InvalidArgumentException::class);
        new EncryptedSessionBlob('c', $nonce, 1);
    }

    /**
     * Набор тестовых данных для проверки неверной длины nonce.
     *
     * @return iterable<string, array{string}> Набор тестовых случаев: [nonce]
     */
    public static function badNonce(): iterable
    {
        yield 'too short' => [''];
        yield 'too long' => [str_repeat('n', 25)];
    }

    /**
     * Проверяет, что нулевая версия ключа отклоняется.
     * Версия должна быть >= 1, чтобы различать текущий и старые ключи при ротации.
     *
     * @return void
     */
    public function testZeroKeyVersionRejected(): void
    {
        // Assert: ожидаем исключение при версии ключа 0
        $this->expectException(InvalidArgumentException::class);
        new EncryptedSessionBlob('c', str_repeat('n', 24), 0);
    }
}
