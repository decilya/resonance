<?php

declare(strict_types=1);

namespace Tests\Unit\Shared\Application\Messaging;

use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Application\Messaging\MalformedMessageException;
use PHPUnit\Framework\TestCase;

/**
 * Тесты чтения полей сообщения: обязательные поля нужного типа либо понятная ошибка «неразбираемо».
 */
final class InboundMessageTest extends TestCase
{
    /**
     * Булево поле читается как есть, строка «true» булевым не считается.
     *
     * @return void
     */
    public function testRequireBoolReadsOnlyRealBooleans(): void
    {
        $message = $this->message('{"passed":false,"text":"true"}');

        self::assertFalse($message->requireBool('passed'));
        $this->expectException(MalformedMessageException::class);
        $message->requireBool('text');
    }

    /**
     * Отсутствующее булево поле — неразбираемое сообщение.
     *
     * @return void
     */
    public function testRequireBoolFailsWhenFieldMissing(): void
    {
        $this->expectException(MalformedMessageException::class);

        $this->message('{}')->requireBool('passed');
    }

    /**
     * Обязательная строка не может быть пустой.
     *
     * @return void
     */
    public function testRequireStringRejectsEmptyValue(): void
    {
        $this->expectException(MalformedMessageException::class);

        $this->message('{"replyId":""}')->requireString('replyId');
    }

    /**
     * Собирает сообщение с заданным телом.
     *
     * @param string $body Тело сообщения
     * @return InboundMessage Сообщение
     */
    private function message(string $body): InboundMessage
    {
        return new InboundMessage('letter.generated', 0, 1, 'key', $body);
    }
}
