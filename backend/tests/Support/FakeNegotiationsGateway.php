<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Message\Application\NegotiationFetchResult;
use App\Module\Message\Application\NegotiationsGatewayInterface;

/**
 * Переписка hh.ru для тестов: заготовленные результаты по номерам переписок.
 */
final class FakeNegotiationsGateway implements NegotiationsGatewayInterface
{
    /** @var array<string, NegotiationFetchResult> Результаты по номеру переписки */
    private array $resultsByNegotiation = [];

    /**
     * Задаёт результат для переписки.
     *
     * @param string $hhNegotiationId Номер переписки
     * @param NegotiationFetchResult $fetchResult Результат
     * @return void
     */
    public function stub(string $hhNegotiationId, NegotiationFetchResult $fetchResult): void
    {
        $this->resultsByNegotiation[$hhNegotiationId] = $fetchResult;
    }

    /**
     * Отдаёт заготовленный результат.
     *
     * @param string $storageState Состояние браузера
     * @param string $hhNegotiationId Номер переписки
     * @return NegotiationFetchResult Результат
     */
    #[\Override]
    public function fetchMessages(string $storageState, string $hhNegotiationId): NegotiationFetchResult
    {
        return $this->resultsByNegotiation[$hhNegotiationId] ?? NegotiationFetchResult::ok([]);
    }
}
