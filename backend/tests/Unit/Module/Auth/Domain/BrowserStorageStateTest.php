<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Auth\Domain;

use App\Module\Auth\Domain\BrowserStorageState;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Тесты проверки формы вставленных данных браузера (TZ 8.2): отсекают мусор до шифрования и обращения к hh.ru.
 */
final class BrowserStorageStateTest extends TestCase
{
    /**
     * Корректные данные принимаются и возвращаются в исходном виде.
     *
     * @return void
     */
    public function testValidStateIsAccepted(): void
    {
        $json = '{"cookies":[{"name":"hhtoken","value":"abc","domain":".hh.ru","path":"/"}],"origins":[]}';

        $state = BrowserStorageState::fromJson($json);

        self::assertSame($json, $state->json);
    }

    /**
     * Некорректные данные: [JSON].
     *
     * @return iterable<string, array{string}>
     */
    public static function invalidStates(): iterable
    {
        yield 'не JSON' => ['это не json'];
        yield 'не объект' => ['"строка"'];
        yield 'нет cookies' => ['{"origins":[]}'];
        yield 'cookies пустой' => ['{"cookies":[]}'];
        yield 'cookie без имени' => ['{"cookies":[{"value":"x","domain":".hh.ru"}]}'];
        yield 'нет ни одного cookie hh.ru' => ['{"cookies":[{"name":"a","value":"b","domain":".example.com"}]}'];
    }

    /**
     * Данные неверной формы отвергаются.
     *
     * @param string $json Вставленные данные
     * @return void
     */
    #[DataProvider('invalidStates')]
    public function testInvalidStateIsRejected(string $json): void
    {
        $this->expectException(InvalidArgumentException::class);

        BrowserStorageState::fromJson($json);
    }
}
