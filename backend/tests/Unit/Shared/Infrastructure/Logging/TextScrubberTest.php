<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\Infrastructure\Logging;

use App\Shared\Infrastructure\Logging\TextScrubber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Тесты маскирования секретов: по одному случаю на каждую семью шаблонов и случаи, где текст трогать нельзя.
 */
final class TextScrubberTest extends TestCase
{
    /**
     * Что маскируется: [исходный текст, ожидаемый текст].
     *
     * @return iterable<string, array{string, string}>
     */
    public static function maskedTexts(): iterable
    {
        yield 'токен Telegram-бота в адресе' => [
            'POST https://api.telegram.org/bot123456:ABC-def_1/sendMessage failed',
            'POST https://api.telegram.org/bot***/sendMessage failed',
        ];
        yield 'Bearer' => ['Authorization: Bearer abc.DEF-123_x', 'Authorization: Bearer ***'];
        yield 'Basic без учёта регистра' => ['header basic dXNlcjpwYXNz=', 'header basic ***'];
        yield 'токен в параметре адреса' => ['GET /api?x=1&access_token=s3cret&y=2', 'GET /api?x=1&access_token=***&y=2'];
        yield 'код в первом параметре' => ['GET /verify?code=123456', 'GET /verify?code=***'];
        yield 'ключ с подчёркиванием' => ['/v1?API_KEY=zzz', '/v1?API_KEY=***'];
        yield 'логин и пароль в адресе' => ['postgres://app:pa55@db:5432/resonance', 'postgres://***@db:5432/resonance'];
    }

    /**
     * Секретная часть заменяется, остальной текст остаётся.
     *
     * @param string $source Исходный текст
     * @param string $expected Ожидаемый текст
     * @return void
     */
    #[DataProvider('maskedTexts')]
    public function testSecretIsMasked(string $source, string $expected): void
    {
        self::assertSame($expected, (new TextScrubber())->scrub($source));
    }

    /**
     * Обычный текст и безобидные параметры не меняются.
     *
     * @return void
     */
    public function testPlainTextIsUntouched(): void
    {
        $plain = 'GET /vacancies?page=2&per_page=50 вернул 500, host=db:5432';

        self::assertSame($plain, (new TextScrubber())->scrub($plain));
    }
}
