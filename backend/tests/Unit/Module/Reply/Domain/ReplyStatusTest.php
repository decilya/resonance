<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Reply\Domain;

use App\Module\Reply\Domain\ReplyStatus;
use PHPUnit\Framework\TestCase;

/**
 * Тесты состояний отклика: набор совпадает с CHECK в базе, правила повтора отправки.
 */
final class ReplyStatusTest extends TestCase
{
    /**
     * Значения состояний совпадают с допустимыми значениями колонки replies.status.
     *
     * @return void
     */
    public function testValuesMatchDatabaseConstraint(): void
    {
        $values = array_map(static fn (ReplyStatus $status): string => $status->value, ReplyStatus::cases());

        self::assertSame(['queued', 'sent', 'invitation', 'writing', 'rejected', 'error', 'limit', 'duplicate'], $values);
    }

    /**
     * Отправлять можно только отклик в очереди или ожидающий освобождения предела.
     *
     * @return void
     */
    public function testOnlyQueuedAndLimitCanBeSent(): void
    {
        self::assertTrue(ReplyStatus::Queued->canBeSent());
        self::assertTrue(ReplyStatus::Limit->canBeSent());
        self::assertFalse(ReplyStatus::Sent->canBeSent());
        self::assertFalse(ReplyStatus::Error->canBeSent());
        self::assertFalse(ReplyStatus::Duplicate->canBeSent());
    }

    /**
     * Ручной повтор (POST /replies/{id}/retry) допустим только из «ошибка» и «предел».
     *
     * @return void
     */
    public function testOnlyErrorAndLimitCanBeRetriedManually(): void
    {
        self::assertTrue(ReplyStatus::Error->canBeRetriedManually());
        self::assertTrue(ReplyStatus::Limit->canBeRetriedManually());
        self::assertFalse(ReplyStatus::Queued->canBeRetriedManually());
        self::assertFalse(ReplyStatus::Sent->canBeRetriedManually());
    }

    /**
     * Переходы по ходу переписки: отказ не откатывается, приглашение не понижается до «пишут».
     *
     * @return void
     */
    public function testConversationPredecessors(): void
    {
        self::assertSame([ReplyStatus::Sent], ReplyStatus::Writing->conversationPredecessors());
        self::assertSame([ReplyStatus::Sent, ReplyStatus::Writing], ReplyStatus::Invitation->conversationPredecessors());
        self::assertContains(ReplyStatus::Invitation, ReplyStatus::Rejected->conversationPredecessors());
        self::assertSame([], ReplyStatus::Queued->conversationPredecessors());
    }
}
