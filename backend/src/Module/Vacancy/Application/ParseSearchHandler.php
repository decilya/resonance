<?php

declare(strict_types=1);

namespace App\Module\Vacancy\Application;

use App\Module\Vacancy\Domain\CodeWordExtractor;
use App\Module\Vacancy\Domain\Vacancy;
use App\Module\Vacancy\Domain\VacancyRepositoryInterface;
use App\Shared\Domain\OutboxEvent;
use App\Shared\Domain\OutboxRecorderInterface;
use App\Shared\Domain\TransactionRunnerInterface;
use Psr\Log\LoggerInterface;

/**
 * Выполняет задание на поиск: обходит выдачу hh.ru, сохраняет новые вакансии
 * и для каждой записывает событие «вакансия найдена» (TZ 4.3, п. 2).
 *
 * Вакансия и событие пишутся одной транзакцией, поэтому частичного состояния не бывает.
 * Повторная обработка того же задания безопасна: известные вакансии пропускаются,
 * а гонку двух получателей снимает уникальный ключ в базе.
 */
final class ParseSearchHandler
{
    /** Сколько страниц выдачи обходим за один цикл (100 вакансий на страницу у hh.ru). */
    private const MAX_PAGES_PER_CYCLE = 3;

    /**
     * @param VacancySearchGatewayInterface $gateway Источник вакансий (hh.ru)
     * @param VacancyRepositoryInterface $vacancies Хранилище вакансий
     * @param CodeWordExtractor $codeWordExtractor Извлечение кодового слова из описания
     * @param OutboxRecorderInterface $outbox Запись исходящих событий
     * @param TransactionRunnerInterface $transactions Граница транзакции
     * @param LoggerInterface $logger Журнал цикла
     */
    public function __construct(
        private readonly VacancySearchGatewayInterface $gateway,
        private readonly VacancyRepositoryInterface $vacancies,
        private readonly CodeWordExtractor $codeWordExtractor,
        private readonly OutboxRecorderInterface $outbox,
        private readonly TransactionRunnerInterface $transactions,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Обрабатывает одно задание на поиск.
     *
     * @param ParseSearchCommand $command Поисковая фраза
     * @return ParseSearchResult Сколько найдено и сколько новых
     * @throws HhRateLimitedException Если hh.ru просит паузу; сообщение не подтверждается
     * @throws HhAccessDeniedException Если открытый API отказал в доступе
     * @throws HhApiUnavailableException Если hh.ru временно недоступен
     */
    public function parseSearch(ParseSearchCommand $command): ParseSearchResult
    {
        $foundCount = 0;
        $newCount = 0;

        $pageNumber = 0;
        do {
            $searchPage = $this->gateway->searchPage($command->queryText, $pageNumber);
            $foundCount += count($searchPage->hhVacancyIds);

            // Описания скачиваем только для неизвестных вакансий — это экономит запросы к hh.ru.
            foreach ($this->vacancies->filterUnknownHhIds($searchPage->hhVacancyIds) as $hhVacancyId) {
                $fetchedVacancy = $this->gateway->fetchDetails($hhVacancyId);
                $vacancy = $fetchedVacancy->withCodeWord($this->codeWordExtractor->extract($fetchedVacancy->description));
                if ($this->saveWithEvent($vacancy)) {
                    ++$newCount;
                }
            }
            ++$pageNumber;
        } while ($pageNumber < $searchPage->totalPages && $pageNumber < self::MAX_PAGES_PER_CYCLE);

        $this->logger->info('Цикл поиска вакансий завершён', [
            'searchQueryId' => $command->searchQueryId,
            'queryText' => $command->queryText,
            'found' => $foundCount,
            'new' => $newCount,
        ]);

        return new ParseSearchResult($foundCount, $newCount);
    }

    /**
     * Сохраняет вакансию и событие одной транзакцией.
     *
     * @param Vacancy $vacancy Новая вакансия
     * @return bool true, если вакансия действительно новая (событие записано); false, если успел другой получатель
     */
    private function saveWithEvent(Vacancy $vacancy): bool
    {
        $wasInserted = false;
        $this->transactions->run(function () use ($vacancy, &$wasInserted): void {
            $wasInserted = $this->vacancies->insertIfNew($vacancy);
            if (!$wasInserted) {
                return;
            }
            $this->outbox->record(new OutboxEvent(
                'vacancy',
                $vacancy->id,
                'vacancy.parsed',
                'vacancy.parsed',
                $vacancy->hhVacancyId,
                ['vacancyId' => $vacancy->id, 'hhVacancyId' => $vacancy->hhVacancyId],
            ));
        });

        return $wasInserted;
    }
}
