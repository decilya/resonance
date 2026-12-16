<?php

declare(strict_types=1);

namespace App\Shared\Application\Messaging;

/**
 * Обработчик сообщений одного топика: разбирает сообщение, вызывает обработчик действия модуля
 * и сообщает, что делать дальше. Тонкий слой, как контроллер: логики предметной области в нём нет.
 */
interface MessageHandlerInterface
{
    /**
     * Топик, сообщения которого обрабатывает этот обработчик (в том числе вернувшиеся через топик повторов).
     *
     * @return string Имя топика
     */
    public function topic(): string;

    /**
     * Обрабатывает сообщение. Исключение трактуется как временная неудача.
     *
     * @param InboundMessage $message Сообщение
     * @return ConsumeOutcome Что делать с сообщением
     * @throws MalformedMessageException Если сообщение нельзя разобрать (постоянная неудача)
     */
    public function handle(InboundMessage $message): ConsumeOutcome;
}
