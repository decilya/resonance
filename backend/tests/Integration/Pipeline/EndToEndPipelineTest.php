<?php

declare(strict_types=1);

namespace Tests\Integration\Pipeline;

use App\Module\Filter\Application\AiDecision;
use App\Module\Filter\Application\FilterVacancyHandler;
use App\Module\Filter\Domain\Rules\StopWordRule;
use App\Module\Filter\Infrastructure\DoctrineFilterSettingsRepository;
use App\Module\Filter\Infrastructure\DoctrineVacancyEvaluationRepository;
use App\Module\Filter\UI\Messaging\FilterVacancyMessageHandler;
use App\Module\Letter\Application\GenerateLetterHandler;
use App\Module\Letter\Domain\LetterValidator;
use App\Module\Letter\Domain\PromptBuilder;
use App\Module\Letter\Infrastructure\DbalActiveResumeProvider;
use App\Module\Letter\Infrastructure\DoctrineLetterSettingsRepository;
use App\Module\Letter\UI\Messaging\GenerateLetterMessageHandler;
use App\Module\Reply\Application\HhReplyClientInterface;
use App\Module\Reply\Application\HhReplyOutcome;
use App\Module\Reply\Application\HhReplyRequest;
use App\Module\Reply\Application\HhReplyStatus;
use App\Module\Reply\Application\HhSessionStateProviderInterface;
use App\Module\Reply\Application\SendReplyHandler;
use App\Module\Reply\Domain\PacingStrategy;
use App\Module\Reply\Infrastructure\DoctrinePacingSettingsRepository;
use App\Module\Reply\Infrastructure\DoctrineReplyQueue;
use App\Module\Reply\Infrastructure\DoctrineReplyRepository;
use App\Module\Reply\UI\Messaging\SendReplyMessageHandler;
use App\Module\Vacancy\Application\EnqueueSearchRequestsHandler;
use App\Module\Vacancy\Application\ParseSearchHandler;
use App\Module\Vacancy\Domain\CodeWordExtractor;
use App\Module\Vacancy\Infrastructure\DbalSearchQueryRepository;
use App\Module\Vacancy\Infrastructure\DoctrineVacancyRepository;
use App\Module\Vacancy\UI\Messaging\ParseSearchMessageHandler;
use App\Shared\Application\Correlation\CorrelationContext;
use App\Shared\Application\Messaging\ConsumerLoop;
use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Application\Messaging\MessageRouter;
use App\Shared\Application\Messaging\MessageSourceInterface;
use App\Shared\Application\Messaging\RecycleLimits;
use App\Shared\Domain\OwnerProviderInterface;
use App\Shared\Domain\RetrySchedule;
use App\Shared\Infrastructure\Kafka\KafkaFailureRouter;
use App\Shared\Infrastructure\Logging\TextScrubber;
use App\Shared\Infrastructure\Outbox\OutboxRecorder;
use App\Shared\Infrastructure\Persistence\DbalTransactionRunner;
use App\Shared\Infrastructure\Persistence\TypedRow;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\ParameterType;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Uid\Uuid;
use Tests\Integration\IntegrationTestCase;
use Tests\Support\CrashOnCommitMessageSource;
use Tests\Support\FakeAiVacancyFilter;
use Tests\Support\FakeEventProducer;
use Tests\Support\FakeLlmProvider;
use Tests\Support\FixedClock;
use Tests\Support\FixedRandom;
use Tests\Support\InMemoryMessageSource;
use Tests\Support\InMemoryReplyWindow;
use Tests\Support\InMemorySendingPause;
use Tests\Support\RecordingHeartbeatReporter;
use Tests\Support\RecordingOperatorNotifier;
use Tests\Support\StopWhenQueueEmpty;
use Tests\Support\VacancyFactory;
use Tests\Unit\Module\Vacancy\FakeVacancySearchGateway;

/**
 * Сквозной тест конвейера на настоящем PostgreSQL: «поиск → вакансия → отбор → письмо → отправка».
 *
 * Настоящие: обработчики модулей, адаптеры сообщений, цикл получателя, хранилища, исходящие события (outbox),
 * запись неудач. Заглушки на границах с внешним миром: выдача hh.ru, оценка и письмо моделью, отправка на hh.ru,
 * окно предела (в памяти), Kafka (события из outbox доставляются циклу получателя напрямую, повторы и очередь
 * необработанных ловит запись в памяти). Главное: повторная доставка любого сообщения не даёт второго отклика.
 */
final class EndToEndPipelineTest extends IntegrationTestCase
{
    private const GOOD_LETTER = 'Пять лет пишу на PHP и Symfony. Делал высоконагруженные API с PostgreSQL и Kafka. Ваш стек совпадает с моим опытом.';

    private const RETRY_TOPIC = 'reply.send.retry';

    private string $userId;

    private FixedClock $clock;

    private FakeVacancySearchGateway $hhSearch;

    private FakeLlmProvider $model;

    private FakeEventProducer $kafkaFailures;

    private SequenceHhReplyClient $hhReplies;

    private MessageRouter $router;

    private CorrelationContext $correlation;

    private DbalTransactionRunner $transactions;

    private OutboxRecorder $outbox;

    /** @var list<InboundMessage> Все сообщения, доставленные из outbox получателям, в порядке доставки */
    private array $deliveredMessages = [];

    private int $nextOffset = 0;

    /**
     * Собирает конвейер: владелец, резюме, поисковая фраза, настоящие обработчики и заглушки границ.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->userId = $this->insertUser();
        $this->insertResumeAndSearchQuery();

        // Дневное время по Москве в будущем: ночная пауза не мешает, а available_at откликов (NOW() базы) уже прошёл.
        $this->clock = new FixedClock(new DateTimeImmutable('2030-06-15 14:00:00', new DateTimeZone('Europe/Moscow')));
        $this->hhSearch = new FakeVacancySearchGateway();
        $this->model = new FakeLlmProvider('ollama', [self::GOOD_LETTER]);
        $this->kafkaFailures = new FakeEventProducer();
        $this->hhReplies = new SequenceHhReplyClient([new HhReplyOutcome(HhReplyStatus::Sent, 'neg-1', '')]);
        $this->correlation = new CorrelationContext();
        $this->transactions = new DbalTransactionRunner($this->connection);
        $this->outbox = new OutboxRecorder($this->connection, $this->correlation);
        $this->router = $this->createRouter();
    }

    /**
     * Полный путь: из двух вакансий одна отсеяна стоп-словом, по другой написано письмо и отправлен ровно один отклик.
     *
     * @return void
     */
    public function testSearchToSentReplyThroughAllStages(): void
    {
        $this->publishTwoVacancies();

        $this->enqueueSearchRequests();
        $this->deliverPendingEvents();

        self::assertSame(2, $this->countRows('vacancies'));
        self::assertSame(2, $this->countRows('vacancy_evaluations'));
        self::assertSame(1, $this->countRows("vacancy_evaluations WHERE hard_filter_passed = FALSE AND hard_filter_reason LIKE 'stop_word:%'"));
        self::assertSame(1, $this->countRows('replies'));
        self::assertSame(1, $this->countRows("replies WHERE status = 'sent' AND hh_negotiation_id = 'neg-1'"));
        self::assertSame(1, $this->hhReplies->callCount());
        self::assertSame(1, count($this->model->receivedRequests), 'письмо писалось только для прошедшей вакансии');
        self::assertSame([], $this->kafkaFailures->sentMessages, 'повторов и очереди необработанных быть не должно');
        self::assertSame(0, $this->countRows('outbox_events WHERE published = FALSE'));
    }

    /**
     * Повторная доставка каждого сообщения конвейера не создаёт ни второго отклика, ни второй отправки на hh.ru,
     * ни новых событий.
     *
     * @return void
     */
    public function testRedeliveryOfEveryStageDoesNotCreateSecondReply(): void
    {
        $this->publishTwoVacancies();
        $this->enqueueSearchRequests();
        $this->deliverPendingEvents();
        $firstDelivery = $this->deliveredMessages;
        $eventsAfterFirstRun = $this->countRows('outbox_events');

        $this->runLoopOver($firstDelivery);

        self::assertSame(1, $this->countRows('replies'));
        self::assertSame(2, $this->countRows('vacancies'));
        self::assertSame(2, $this->countRows('vacancy_evaluations'));
        self::assertSame(1, $this->hhReplies->callCount(), 'на hh.ru второй отклик не уходит');
        self::assertSame($eventsAfterFirstRun, $this->countRows('outbox_events'), 'повторная обработка не пишет новых событий');
        self::assertSame([], $this->kafkaFailures->sentMessages);
    }

    /**
     * Временный отказ hh.ru: сообщение уходит в топик повторов с попыткой 2 и сроком, а после наступления срока
     * то же сообщение из топика повторов обрабатывается тем же обработчиком и отправляет отклик ровно один раз.
     *
     * @return void
     */
    public function testTemporaryHhFailureIsRetriedThroughRetryTopicAndSentOnce(): void
    {
        $this->hhReplies = new SequenceHhReplyClient([
            new HhReplyOutcome(HhReplyStatus::TemporaryFailure, null, 'hh.ru 502'),
            new HhReplyOutcome(HhReplyStatus::Sent, 'neg-7', ''),
        ]);
        $this->router = $this->createRouter();
        $this->publishTwoVacancies();
        $this->enqueueSearchRequests();

        $this->deliverPendingEvents();

        self::assertSame(1, $this->countRows("replies WHERE status = 'queued'"));
        self::assertCount(1, $this->kafkaFailures->sentMessages);
        $retryMessage = $this->kafkaFailures->sentMessages[0];
        self::assertSame(self::RETRY_TOPIC, $retryMessage['topic']);
        self::assertSame('2', $retryMessage['headers'][InboundMessage::HEADER_ATTEMPT]);
        self::assertSame('letter.generated', $retryMessage['headers'][InboundMessage::HEADER_SOURCE_TOPIC]);

        $this->clock->travelTo($this->clock->now()->modify('+31 seconds'));
        $this->runLoopOver([new InboundMessage(self::RETRY_TOPIC, 0, 0, $retryMessage['key'], $retryMessage['body'], $retryMessage['headers'])]);

        self::assertSame(1, $this->countRows("replies WHERE status = 'sent' AND hh_negotiation_id = 'neg-7'"));
        self::assertSame(2, $this->hhReplies->callCount());
        self::assertCount(1, $this->kafkaFailures->sentMessages, 'после успеха новых повторов нет');
    }

    /**
     * Процесс «убит» после отправки отклика, но до подтверждения сообщения: сообщение приходит снова,
     * отклик уже отправлен, второй раз на hh.ru не уходит.
     *
     * @return void
     */
    public function testCrashBetweenSendAndCommitDoesNotCauseSecondSend(): void
    {
        $this->publishTwoVacancies();
        $this->enqueueSearchRequests();
        $this->deliverPendingEvents(except: ['letter.generated']);
        $letterGenerated = $this->takeUnpublishedEvents(['letter.generated']);
        self::assertCount(1, $letterGenerated);

        $queue = $this->inMemorySource($letterGenerated);
        try {
            $this->createLoop(new CrashOnCommitMessageSource($queue), new StopWhenQueueEmpty($queue))->run();
            self::fail('Ожидалось «убийство» процесса до подтверждения');
        } catch (RuntimeException) {
            self::assertSame(1, $this->countRows("replies WHERE status = 'sent'"), 'отклик успел уйти на hh.ru');
        }

        // После перезапуска Kafka отдаёт то же неподтверждённое сообщение.
        $this->runLoopOver($letterGenerated);

        self::assertSame(1, $this->hhReplies->callCount(), 'повторная обработка не отправляет второй отклик');
        self::assertSame(1, $this->countRows('replies'));
        self::assertSame([], $this->kafkaFailures->sentMessages);
    }

    /**
     * Создаёт резюме владельца и включённую поисковую фразу «php symfony».
     *
     * @return void
     */
    private function insertResumeAndSearchQuery(): void
    {
        $this->connection->executeStatement(
            'INSERT INTO resumes (id, user_id, hh_resume_id, title, content_json, is_active) VALUES (:id, :userId, :hhResumeId, :title, CAST(:content AS jsonb), TRUE)',
            ['id' => Uuid::v7()->toRfc4122(), 'userId' => $this->userId, 'hhResumeId' => 'hh-resume-1', 'title' => 'PHP-разработчик', 'content' => '{"text":"Пять лет PHP, Symfony, Kafka"}'],
        );
        $this->connection->executeStatement(
            'INSERT INTO search_queries (id, user_id, query_text, is_active) VALUES (:id, :userId, :queryText, :isActive)',
            ['id' => Uuid::v7()->toRfc4122(), 'userId' => $this->userId, 'queryText' => 'php symfony', 'isActive' => true],
            ['isActive' => ParameterType::BOOLEAN],
        );
    }

    /**
     * Выдача hh.ru на фразу: подходящая вакансия и вакансия со стоп-словом (стоп-слово задано в настройках отбора).
     *
     * @return void
     */
    private function publishTwoVacancies(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $this->hhSearch->publish('php symfony', [
            VacancyFactory::create(hhVacancyId: 'e2e-ok-' . $suffix, description: 'Ищем PHP-разработчика на Symfony.'),
            VacancyFactory::create(hhVacancyId: 'e2e-stop-' . $suffix, description: 'Работа в стартапе без выходных.'),
        ]);
        $filterSettings = new DoctrineFilterSettingsRepository($this->connection);
        $filterSettings->save($this->userId, new \App\Module\Filter\Domain\FilterSettings(null, true, [], [], [], ['стартапе'], [], true, ''));
    }

    /**
     * Планировщик ставит задания на поиск (настоящий обработчик, запись в outbox).
     *
     * @return void
     */
    private function enqueueSearchRequests(): void
    {
        (new EnqueueSearchRequestsHandler(new DbalSearchQueryRepository($this->connection), $this->outbox, $this->transactions))->enqueueSearchRequests();
    }

    /**
     * Собирает маршрутизатор с четырьмя настоящими адаптерами над настоящими хранилищами и заглушками границ.
     *
     * @return MessageRouter Маршрутизатор сообщений по топикам
     */
    private function createRouter(): MessageRouter
    {
        $vacancies = new DoctrineVacancyRepository($this->connection);
        $owner = new class ($this->userId) implements OwnerProviderInterface {
            /**
             * @param string $ownerId Владелец теста
             */
            public function __construct(private readonly string $ownerId)
            {
            }

            /**
             * Отдаёт владельца теста.
             *
             * @return string UUID
             */
            #[\Override]
            public function ownerId(): string
            {
                return $this->ownerId;
            }
        };
        $sessionState = new class implements HhSessionStateProviderInterface {
            /**
             * Отдаёт условное состояние браузера.
             *
             * @param string $userId Владелец
             * @return string JSON состояния
             */
            #[\Override]
            public function storageStateFor(string $userId): string
            {
                return '{"cookies":[]}';
            }
        };

        $evaluations = new DoctrineVacancyEvaluationRepository($this->connection);

        return new MessageRouter([
            new ParseSearchMessageHandler(new ParseSearchHandler($this->hhSearch, $vacancies, new CodeWordExtractor(), $this->outbox, $this->transactions, new NullLogger())),
            new FilterVacancyMessageHandler(
                new FilterVacancyHandler([new StopWordRule()], new FakeAiVacancyFilter(new AiDecision(true, 85, 'подходит')), $evaluations, $this->outbox, $this->transactions),
                $vacancies,
                new DoctrineFilterSettingsRepository($this->connection),
                $owner,
            ),
            new GenerateLetterMessageHandler(
                new GenerateLetterHandler($this->model, new PromptBuilder(), new LetterValidator(), new DoctrineReplyQueue($this->connection), $this->outbox, $this->transactions, new NullLogger()),
                $vacancies,
                new DoctrineLetterSettingsRepository($this->connection),
                new DbalActiveResumeProvider($this->connection),
            ),
            new SendReplyMessageHandler(
                new SendReplyHandler(
                    new DoctrineReplyRepository($this->connection),
                    $this->hhReplies,
                    new InMemoryReplyWindow(),
                    new PacingStrategy(new FixedRandom(0)),
                    $sessionState,
                    new InMemorySendingPause(),
                    new RecordingOperatorNotifier(),
                    $this->outbox,
                    $this->transactions,
                    $this->clock,
                    new RetrySchedule(new FixedRandom(0)),
                    180,
                    200,
                ),
                new DoctrinePacingSettingsRepository($this->connection),
            ),
        ]);
    }

    /**
     * Доставляет получателям события из outbox, пока они не кончатся: каждое событие публикуется (помечается),
     * превращается в сообщение и обрабатывается циклом получателя; события без получателя (reply.sent) только помечаются.
     *
     * @param list<string> $except Топики, события которых пока не доставлять
     * @return void
     */
    private function deliverPendingEvents(array $except = []): void
    {
        for ($round = 0; $round < 10; ++$round) {
            $messages = $this->takeUnpublishedEvents(null, $except);
            if ($messages === []) {
                return;
            }
            $this->runLoopOver($messages);
        }
        self::fail('Конвейер не успокоился за 10 кругов: события порождают друг друга бесконечно');
    }

    /**
     * Забирает неопубликованные события outbox как сообщения и помечает их опубликованными.
     *
     * @param list<string>|null $onlyTopics Брать только эти топики; null — все, у которых есть получатель
     * @param list<string> $except Топики, которые не трогать
     * @return list<InboundMessage> Сообщения в порядке создания событий
     */
    private function takeUnpublishedEvents(?array $onlyTopics = null, array $except = []): array
    {
        $handledTopics = ['vacancy.search.request', 'vacancy.parsed', 'vacancy.filtered', 'letter.generated'];
        $messages = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, topic, payload FROM outbox_events WHERE published = FALSE ORDER BY created_at, id') as $row) {
            $eventRow = new TypedRow($row);
            $topic = $eventRow->string('topic');
            if (in_array($topic, $except, true) || ($onlyTopics !== null && !in_array($topic, $onlyTopics, true))) {
                continue;
            }
            $this->connection->executeStatement('UPDATE outbox_events SET published = TRUE WHERE id = :id', ['id' => $eventRow->string('id')]);
            if (!in_array($topic, $handledTopics, true)) {
                continue;
            }

            $envelope = json_decode($eventRow->string('payload'), true, 16, JSON_THROW_ON_ERROR);
            self::assertIsArray($envelope);
            $messageKey = $envelope['messageKey'] ?? '';
            $correlationId = $envelope['correlationId'] ?? '';
            self::assertIsString($messageKey);
            self::assertIsString($correlationId);
            $message = new InboundMessage(
                $topic,
                0,
                $this->nextOffset++,
                $messageKey,
                json_encode($envelope['data'] ?? [], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                [InboundMessage::HEADER_CORRELATION_ID => $correlationId],
            );
            $this->deliveredMessages[] = $message;
            $messages[] = $message;
        }

        return $messages;
    }

    /**
     * Прогоняет сообщения через настоящий цикл получателя до пустой очереди.
     *
     * @param list<InboundMessage> $messages Сообщения
     * @return void
     */
    private function runLoopOver(array $messages): void
    {
        $source = $this->inMemorySource($messages);
        $this->createLoop($source, new StopWhenQueueEmpty($source))->run();
    }

    /**
     * Источник в памяти с заданными сообщениями.
     *
     * @param list<InboundMessage> $messages Сообщения
     * @return InMemoryMessageSource Источник
     */
    private function inMemorySource(array $messages): InMemoryMessageSource
    {
        $source = new InMemoryMessageSource($this->clock);
        foreach ($messages as $message) {
            $source->push($message);
        }

        return $source;
    }

    /**
     * Собирает настоящий цикл получателя над заданным источником; неудачи пишутся в заглушку Kafka.
     *
     * @param MessageSourceInterface $source Источник сообщений
     * @param StopWhenQueueEmpty $stopSignal Сигнал остановки
     * @return ConsumerLoop Цикл
     */
    private function createLoop(MessageSourceInterface $source, StopWhenQueueEmpty $stopSignal): ConsumerLoop
    {
        return new ConsumerLoop(
            'e2e',
            $source,
            $this->router,
            new KafkaFailureRouter($this->kafkaFailures, $this->clock, new TextScrubber(), self::RETRY_TOPIC, ['letter.generated' => 'dlq.reply.send', 'vacancy.filtered' => 'dlq.letter.generate']),
            new RetrySchedule(new FixedRandom(0)),
            new RecordingHeartbeatReporter(),
            $this->clock,
            $this->correlation,
            new RecordingOperatorNotifier(),
            new NullLogger(),
            $stopSignal,
            new RecycleLimits(500, 3600, 128 * 1024 * 1024),
        );
    }

    /**
     * Считает строки таблицы (с необязательным условием после имени таблицы).
     *
     * @param string $tableAndCondition Имя таблицы, затем при необходимости «WHERE ...»
     * @return int Число строк
     */
    private function countRows(string $tableAndCondition): int
    {
        return $this->fetchInteger('SELECT COUNT(*) FROM ' . $tableAndCondition);
    }
}

/**
 * Заглушка hh.ru для сквозного теста: отдаёт заранее заданные исходы по очереди, последний повторяется; считает вызовы.
 */
final class SequenceHhReplyClient implements HhReplyClientInterface
{
    private int $calls = 0;

    /**
     * @param non-empty-list<HhReplyOutcome> $outcomes Исходы по порядку вызовов
     */
    public function __construct(private readonly array $outcomes)
    {
    }

    /**
     * Отдаёт следующий исход.
     *
     * @param HhReplyRequest $request Запрос (не используется)
     * @return HhReplyOutcome Исход
     */
    #[\Override]
    public function send(HhReplyRequest $request): HhReplyOutcome
    {
        $outcome = $this->outcomes[min($this->calls, count($this->outcomes) - 1)];
        ++$this->calls;

        return $outcome;
    }

    /**
     * Сколько раз вызывали hh.ru.
     *
     * @return int Число вызовов
     */
    public function callCount(): int
    {
        return $this->calls;
    }
}
