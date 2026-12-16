<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\Application\Correlation;

use App\Shared\Application\Correlation\CorrelationContext;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Тесты хранилища сквозного номера цепочки.
 *
 * Сквозной номер должен жить на протяжении одной обработки и совпадать
 * во всех журналах и заголовках сообщений этой цепочки.
 */
final class CorrelationContextTest extends TestCase
{
    /**
     * Если номер ещё не задан, он создаётся сам и дальше не меняется.
     *
     * @return void
     */
    public function testCreatesStableIdWhenNoneAdopted(): void
    {
        $context = new CorrelationContext();

        $firstCall = $context->current();

        self::assertTrue(Uuid::isValid($firstCall));
        self::assertSame($firstCall, $context->current());
    }

    /**
     * Номер из заголовка входящего сообщения принимается как есть.
     *
     * @return void
     */
    public function testAdoptsIdFromIncomingMessage(): void
    {
        $context = new CorrelationContext();
        $incomingId = Uuid::v7()->toRfc4122();

        $context->adopt($incomingId);

        self::assertSame($incomingId, $context->current());
    }

    /**
     * Мусор вместо номера отвергается: иначе цепочку нельзя будет собрать из журналов.
     *
     * @return void
     */
    public function testRejectsMalformedId(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new CorrelationContext())->adopt('not-a-uuid');
    }

    /**
     * Начало новой цепочки сбрасывает прежний номер.
     *
     * @return void
     */
    public function testStartNewReplacesPreviousId(): void
    {
        $context = new CorrelationContext();
        $previousId = $context->current();

        $newId = $context->startNew();

        self::assertNotSame($previousId, $newId);
        self::assertSame($newId, $context->current());
    }
}
