<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Auth\Infrastructure;

use App\Module\Auth\Domain\EncryptedSessionBlob;
use App\Module\Auth\Infrastructure\SodiumSessionCipher;
use App\Module\Auth\Infrastructure\SessionDecryptionFailedException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Тесты для шифратора сессий на основе libsodium (XSalsa20-Poly1305).
 *
 * Проверяет:
 * - Шифрование и расшифровку (round-trip)
 * - Уникальность nonce при каждом шифровании (защита от повторного использования nonce)
 * - Обнаружение подделки шифртекста (аутентификация)
 * - Отказ при неверном ключе
 * - Валидацию ключа при создании
 * - Доступность версии ключа
 *
 * Эти тесты пишутся ДО реализации класса (TDD Red-Green-Refactor).
 */
final class SodiumSessionCipherTest extends TestCase
{
    /** @var string Base64-кодированный 32-байтный ключ шифрования */
    private string $key;

    /**
     * Настраивает тестовое окружение: генерирует случайный ключ перед каждым тестом.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        // Генерируем случайный 32-байтный ключ и кодируем в base64 для передачи через конструктор
        $this->key = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
    }

    /**
     * Проверяет полный цикл шифрования-расшифровки: исходный текст восстанавливается точно.
     * Также проверяет, что версия ключа сохраняется в blob.
     *
     * @return void
     */
    public function testRoundTripReturnsOriginal(): void
    {
        // Arrange: создаём шифратор и тестовые данные (JSON с cookies)
        $cipher = new SodiumSessionCipher($this->key, 1);
        $secret = '{"cookies":"sid=abc; csrf=def","origin":"hh.ru"}';

        // Act: шифруем данные
        $blob = $cipher->encrypt($secret);

        // Assert: расшифровка возвращает исходный текст, версия ключа = 1
        self::assertSame($secret, $cipher->decrypt($blob));
        self::assertSame(1, $blob->keyVersion);
    }

    /**
     * Проверяет, что два шифрования одного текста дают разные результаты.
     * Это критично: повторное использование nonce с одним ключом ломает безопасность XSalsa20.
     *
     * @return void
     */
    public function testTwoEncryptionsDifferByNonce(): void
    {
        // Arrange: создаём шифратор и фиксированный текст
        $cipher = new SodiumSessionCipher($this->key, 1);
        $secret = 'same-plaintext';

        // Act: шифруем один и тот же текст дважды
        $first = $cipher->encrypt($secret);
        $second = $cipher->encrypt($secret);

        // Assert: nonce и шифртекст должны отличаться (случайный nonce каждый раз)
        self::assertNotSame($first->nonce, $second->nonce);
        self::assertNotSame($first->ciphertext, $second->ciphertext);
    }

    /**
     * Проверяет, что подделка шифртекста обнаруживается при расшифровке.
     * XSalsa20-Poly1305 — это AEAD (Authenticated Encryption), поэтому любое изменение
     * шифртекста должно приводить к ошибке расшифровки.
     *
     * @return void
     */
    public function testTamperedCiphertextFails(): void
    {
        // Arrange: шифруем данные, затем подделываем каждый байт шифртекста (XOR с 0x01)
        $cipher = new SodiumSessionCipher($this->key, 1);
        $blob = $cipher->encrypt('secret-data');

        $tampered = new EncryptedSessionBlob(
            $blob->ciphertext ^ str_repeat("\x01", strlen($blob->ciphertext)),
            $blob->nonce,
            $blob->keyVersion
        );

        // Assert: расшифровка подделанного blob должна выбросить исключение
        $this->expectException(SessionDecryptionFailedException::class);
        $cipher->decrypt($tampered);
    }

    /**
     * Проверяет, что расшифровка blob, зашифрованного другим ключом, невозможна.
     * Это базовое свойство симметричного шифрования.
     *
     * @return void
     */
    public function testWrongKeyFails(): void
    {
        // Arrange: шифруем данные одним ключом, создаём шифратор с другим ключом
        $cipher = new SodiumSessionCipher($this->key, 1);
        $blob = $cipher->encrypt('secret-data');
        $otherKey = base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
        $other = new SodiumSessionCipher($otherKey, 1);

        // Assert: расшифровка чужим ключом должна выбросить исключение
        $this->expectException(SessionDecryptionFailedException::class);
        $other->decrypt($blob);
    }

    /**
     * Проверяет, что невалидный ключ (не base64 или неверной длины) отклоняется при создании.
     * Ключ должен быть ровно 32 байта (SODIUM_CRYPTO_SECRETBOX_KEYBYTES) после декодирования.
     *
     * @return void
     */
    public function testInvalidKeyRejected(): void
    {
        // Assert: ожидаем исключение при передаче слишком короткого ключа
        $this->expectException(InvalidArgumentException::class);
        new SodiumSessionCipher(base64_encode('too-short'), 1);
    }

    /**
     * Проверяет, что версия ключа доступна через getter.
     * Версия нужна для ротации: при смене ключа старые сессии помечены старой версией,
     * и обработчик ротации знает, каким ключом их расшифровать.
     *
     * @return void
     */
    public function testKeyVersionExposed(): void
    {
        // Arrange: создаём шифратор с версией 7
        $cipher = new SodiumSessionCipher($this->key, 7);

        // Assert: getter возвращает версию 7
        self::assertSame(7, $cipher->keyVersion());
    }
}
