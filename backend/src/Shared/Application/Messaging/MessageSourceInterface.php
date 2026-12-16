<?php

declare(strict_types=1);

namespace App\Shared\Application\Messaging;

/**
 * Источник сообщений для получателя: чтение, ручное подтверждение и отсрочка сообщения без потери.
 */
interface MessageSourceInterface
{
    /**
     * Берёт следующее сообщение; отложенное сообщение, срок которого пришёл, возвращается раньше новых.
     *
     * @param int $timeoutMilliseconds Сколько ждать сообщения
     * @return InboundMessage|null Сообщение либо null, если за время ожидания ничего нет (осмысленное «пока пусто»)
     */
    public function poll(int $timeoutMilliseconds): ?InboundMessage;

    /**
     * Подтверждает сообщение: после этого оно не будет прочитано группой повторно.
     * Вызывается только после того, как действие выполнено (TZ 5.3).
     *
     * @param InboundMessage $message Обработанное сообщение
     * @return void
     */
    public function commit(InboundMessage $message): void;

    /**
     * Откладывает сообщение: раздел приостанавливается до указанного момента, сообщение не подтверждается
     * (при падении процесса оно будет прочитано заново) и вернётся из poll() по наступлении срока.
     *
     * @param InboundMessage $message Сообщение, обрабатывать которое рано
     * @param int $notBefore Момент, с которого можно обрабатывать (unix-секунды)
     * @return void
     */
    public function deferUntil(InboundMessage $message, int $notBefore): void;

    /**
     * Закрывает источник: отдаёт разделы группе, подтверждённые позиции сохраняются.
     *
     * @return void
     */
    public function close(): void;
}
