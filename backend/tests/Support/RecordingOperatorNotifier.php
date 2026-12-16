<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Shared\Domain\OperatorNotifierInterface;

/**
 * Уведомитель для тестов: складывает сообщения владельцу в список.
 */
final class RecordingOperatorNotifier implements OperatorNotifierInterface
{
    /** @var list<string> */
    public array $notifications = [];

    /**
     * Запоминает уведомление.
     *
     * @param string $message Текст для владельца
     * @return void
     */
    #[\Override]
    public function notify(string $message): void
    {
        $this->notifications[] = $message;
    }
}
