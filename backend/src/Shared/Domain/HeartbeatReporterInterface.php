<?php

declare(strict_types=1);

namespace App\Shared\Domain;

/**
 * Сообщает наблюдению, что долгоживущий процесс (получатель Kafka, отправитель событий) жив.
 *
 * Процесс без сердцебиения дольше 90 секунд считается протухшим (TZ 5.6).
 */
interface HeartbeatReporterInterface
{
    /**
     * Фиксирует, что процесс жив прямо сейчас.
     *
     * @param string $processName Имя процесса, например "vacancy-parser" или "outbox-publisher"
     * @return void
     */
    public function beat(string $processName): void;
}
