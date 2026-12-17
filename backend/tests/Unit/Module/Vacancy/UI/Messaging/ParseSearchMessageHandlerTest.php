<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Vacancy\UI\Messaging;

use App\Module\Vacancy\Application\HhAccessDeniedException;
use App\Module\Vacancy\Application\HhApiUnavailableException;
use App\Module\Vacancy\Application\HhRateLimitedException;
use App\Module\Vacancy\Application\ParseSearchHandler;
use App\Module\Vacancy\Application\VacancySearchGatewayInterface;
use App\Module\Vacancy\Domain\CodeWordExtractor;
use App\Module\Vacancy\UI\Messaging\ParseSearchMessageHandler;
use App\Shared\Application\Messaging\ConsumeOutcomeKind;
use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Application\Messaging\MalformedMessageException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Support\RecordingOutboxRecorder;
use Tests\Support\ThrowingVacancySearchGateway;
use Tests\Support\VacancyFactory;
use Tests\Unit\Module\Vacancy\FakeVacancySearchGateway;
use Tests\Unit\Module\Vacancy\InMemoryVacancyRepository;

/**
 * Тесты адаптера «vacancy.search.request → поиск вакансий»: разбор сообщения и сопоставление неудач hh.ru с исходами.
 */
final class ParseSearchMessageHandlerTest extends TestCase
{
    private RecordingOutboxRecorder $outbox;

    /**
     * Готовит записывающего события.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->outbox = new RecordingOutboxRecorder();
    }

    /**
     * Обработчик отвечает за топик задания на поиск.
     *
     * @return void
     */
    public function testHandlesSearchRequestTopic(): void
    {
        self::assertSame('vacancy.search.request', $this->createHandler(new FakeVacancySearchGateway())->topic());
    }

    /**
     * Успешный поиск: новая вакансия сохранена, событие записано, сообщение подтверждается.
     *
     * @return void
     */
    public function testSuccessfulSearchIsDone(): void
    {
        $gateway = new FakeVacancySearchGateway();
        $gateway->publish('php symfony', [VacancyFactory::create(hhVacancyId: '1')]);

        $outcome = $this->createHandler($gateway)->handle($this->message(['searchQueryId' => 'q-1', 'queryText' => 'php symfony']));

        self::assertSame(ConsumeOutcomeKind::Done, $outcome->kind);
        self::assertCount(1, $this->outbox->events);
        self::assertSame('vacancy.parsed', $this->outbox->events[0]->topic);
    }

    /**
     * 429 от hh.ru откладывает сообщение на время из ответа, не считая неудачей.
     *
     * @return void
     */
    public function testRateLimitPostponesForRetryAfter(): void
    {
        $outcome = $this->createHandler(new ThrowingVacancySearchGateway(new HhRateLimitedException(120)))
            ->handle($this->message(['searchQueryId' => 'q-1', 'queryText' => 'php']));

        self::assertSame(ConsumeOutcomeKind::Postpone, $outcome->kind);
        self::assertSame(120, $outcome->delaySeconds);
    }

    /**
     * Временная недоступность hh.ru — повтор по расписанию.
     *
     * @return void
     */
    public function testUnavailableHhIsRetried(): void
    {
        $outcome = $this->createHandler(new ThrowingVacancySearchGateway(new HhApiUnavailableException('500')))
            ->handle($this->message(['searchQueryId' => 'q-1', 'queryText' => 'php']));

        self::assertSame(ConsumeOutcomeKind::Retry, $outcome->kind);
        self::assertSame(0, $outcome->delaySeconds);
    }

    /**
     * Отказ в доступе открытому API — постоянная неудача.
     *
     * @return void
     */
    public function testAccessDeniedIsDeadLettered(): void
    {
        $outcome = $this->createHandler(new ThrowingVacancySearchGateway(new HhAccessDeniedException('403')))
            ->handle($this->message(['searchQueryId' => 'q-1', 'queryText' => 'php']));

        self::assertSame(ConsumeOutcomeKind::DeadLetter, $outcome->kind);
    }

    /**
     * Сообщение без текста запроса неразбираемо.
     *
     * @return void
     */
    public function testMessageWithoutQueryTextIsMalformed(): void
    {
        $this->expectException(MalformedMessageException::class);

        $this->createHandler(new FakeVacancySearchGateway())->handle($this->message(['searchQueryId' => 'q-1']));
    }

    /**
     * Собирает адаптер с настоящим обработчиком поиска и подменённым hh.ru.
     *
     * @param VacancySearchGatewayInterface $gateway Поиск hh.ru
     * @return ParseSearchMessageHandler Адаптер
     */
    private function createHandler(VacancySearchGatewayInterface $gateway): ParseSearchMessageHandler
    {
        return new ParseSearchMessageHandler(new ParseSearchHandler(
            $gateway,
            new InMemoryVacancyRepository(),
            new CodeWordExtractor(),
            $this->outbox,
            new ImmediateTransactionRunner(),
            new NullLogger(),
        ));
    }

    /**
     * Собирает сообщение из топика поиска.
     *
     * @param array<string, string> $body Поля тела
     * @return InboundMessage Сообщение
     */
    private function message(array $body): InboundMessage
    {
        return new InboundMessage('vacancy.search.request', 0, 1, 'q-1', json_encode($body, JSON_THROW_ON_ERROR));
    }
}
