<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Vacancy\Application;

use App\Module\Vacancy\Application\ParseSearchCommand;
use App\Module\Vacancy\Application\ParseSearchHandler;
use App\Module\Vacancy\Domain\CodeWordExtractor;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Tests\Support\RecordingOutboxRecorder;
use Tests\Support\VacancyFactory;
use Tests\Unit\Module\Vacancy\FakeVacancySearchGateway;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Unit\Module\Vacancy\InMemoryVacancyRepository;

/**
 * Тесты обработчика задания на поиск вакансий (TZ 8.3).
 *
 * Границы подменены: поиск hh.ru — заготовкой, хранилище — памятью,
 * исходящие события — записывающим. Правила предметной области (код. слово) — настоящие.
 */
final class ParseSearchHandlerTest extends TestCase
{
    private FakeVacancySearchGateway $gateway;

    private InMemoryVacancyRepository $vacancies;

    private RecordingOutboxRecorder $outbox;

    private ParseSearchHandler $handler;

    /**
     * Собирает обработчик с подменёнными границами.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->gateway = new FakeVacancySearchGateway();
        $this->vacancies = new InMemoryVacancyRepository();
        $this->outbox = new RecordingOutboxRecorder();
        $this->handler = new ParseSearchHandler(
            $this->gateway,
            $this->vacancies,
            new CodeWordExtractor(),
            $this->outbox,
            new ImmediateTransactionRunner(),
            new NullLogger(),
        );
    }

    /**
     * Новые вакансии сохраняются, по каждой пишется событие с ключом — номером вакансии на hh.ru.
     *
     * @return void
     */
    public function testNewVacanciesAreSavedWithEvents(): void
    {
        $this->gateway->publish('python', [VacancyFactory::create('1'), VacancyFactory::create('2')]);

        $result = $this->handler->parseSearch(new ParseSearchCommand('q-1', 'python'));

        self::assertSame(2, $result->foundCount);
        self::assertSame(2, $result->newCount);
        self::assertCount(2, $this->vacancies->all());
        self::assertSame(['1', '2'], array_map(static fn ($event) => $event->messageKey, $this->outbox->events));
        self::assertSame('vacancy.parsed', $this->outbox->events[0]->topic);
    }

    /**
     * Уже известная вакансия пропускается: ни повторной загрузки описания, ни второго события.
     *
     * @return void
     */
    public function testKnownVacancyIsSkippedWithoutFetchingDetails(): void
    {
        $this->vacancies->insertIfNew(VacancyFactory::create('1'));
        $this->gateway->publish('python', [VacancyFactory::create('1'), VacancyFactory::create('2')]);

        $result = $this->handler->parseSearch(new ParseSearchCommand('q-1', 'python'));

        self::assertSame(2, $result->foundCount);
        self::assertSame(1, $result->newCount);
        self::assertSame(['2'], $this->gateway->fetchedDetailIds);
        self::assertCount(1, $this->outbox->events);
    }

    /**
     * Повторный запуск того же задания не создаёт дублей и событий (идемпотентность).
     *
     * @return void
     */
    public function testRepeatedRunIsIdempotent(): void
    {
        $this->gateway->publish('python', [VacancyFactory::create('1')]);

        $this->handler->parseSearch(new ParseSearchCommand('q-1', 'python'));
        $secondRun = $this->handler->parseSearch(new ParseSearchCommand('q-1', 'python'));

        self::assertSame(0, $secondRun->newCount);
        self::assertCount(1, $this->vacancies->all());
        self::assertCount(1, $this->outbox->events);
    }

    /**
     * Кодовое слово извлекается из описания и сохраняется вместе с вакансией.
     *
     * @return void
     */
    public function testCodeWordIsExtractedAndStored(): void
    {
        $this->gateway->publish('python', [VacancyFactory::create('1', description: 'Напишите слово Радуга в отклике.')]);

        $this->handler->parseSearch(new ParseSearchCommand('q-1', 'python'));

        self::assertSame('Радуга', $this->vacancies->all()[0]->codeWord);
    }

    /**
     * Обходятся все страницы выдачи, но не больше установленного предела страниц.
     *
     * @return void
     */
    public function testWalksSeveralPagesUpToLimit(): void
    {
        $vacanciesOnTwoPages = [];
        for ($number = 1; $number <= 4; ++$number) {
            $vacanciesOnTwoPages[] = VacancyFactory::create((string) $number);
        }
        $this->gateway->publish('python', $vacanciesOnTwoPages, pageSize: 2);

        $result = $this->handler->parseSearch(new ParseSearchCommand('q-1', 'python'));

        self::assertSame(4, $result->foundCount);
        self::assertSame(4, $result->newCount);
    }

    /**
     * Пустая выдача — не ошибка: ноль найденных, ноль новых.
     *
     * @return void
     */
    public function testEmptySearchGivesZeroCounts(): void
    {
        $result = $this->handler->parseSearch(new ParseSearchCommand('q-1', 'ничего-нет'));

        self::assertSame(0, $result->foundCount);
        self::assertSame(0, $result->newCount);
    }
}
