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
    private array $resultsByVacancy = [];

    /**
     * Задаёт результат для переписки.
     *
     * @param string $hhVacancyId Номер вакансии на hh.ru
     * @param NegotiationFetchResult $fetchResult Результат
     * @return void
     */
    public function stub(string $hhVacancyId, NegotiationFetchResult $fetchResult): void
    {
        $this->resultsByVacancy[$hhVacancyId] = $fetchResult;
    }

    /**
     * Отдаёт заготовленный результат.
     *
     * @param string $storageState Состояние браузера
     * @param string $hhVacancyId Номер вакансии на hh.ru
     * @return NegotiationFetchResult Результат
     */
    #[\Override]
    public function fetchMessages(string $storageState, string $hhVacancyId): NegotiationFetchResult
    {
        return $this->resultsByVacancy[$hhVacancyId] ?? NegotiationFetchResult::ok([]);
    }
}
