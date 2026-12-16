<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Shared\Domain\HeartbeatReporterInterface;

/**
 * Сердцебиение для тестов: запоминает имена процессов, которые «стукнули».
 */
final class RecordingHeartbeatReporter implements HeartbeatReporterInterface
{
    /** @var list<string> */
    public array $beats = [];

    /**
     * Запоминает удар процесса.
     *
     * @param string $processName Имя процесса
     * @return void
     */
    #[\Override]
    public function beat(string $processName): void
    {
        $this->beats[] = $processName;
    }
}
