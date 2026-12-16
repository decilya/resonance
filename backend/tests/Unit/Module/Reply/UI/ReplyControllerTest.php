<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Reply\UI;

use App\Module\Reply\Application\ListRepliesQueryHandler;
use App\Module\Reply\Application\ListReplyMessagesQueryHandler;
use App\Module\Reply\Application\MarkBadLetterHandler;
use App\Module\Reply\Application\ReplyListItem;
use App\Module\Reply\Application\ReplyListTab;
use App\Module\Reply\Application\ReplyMessageView;
use App\Module\Reply\Application\ReplyPage;
use App\Module\Reply\Application\ReplyReadModelInterface;
use App\Module\Reply\Application\RetryReplyHandler;
use App\Module\Reply\Domain\ReplyStatus;
use App\Module\Reply\Domain\ReplyToSend;
use App\Module\Reply\UI\Http\ReplyController;
use App\Module\Reply\UI\Http\ReplyListParams;
use DateTimeImmutable;
use OutOfBoundsException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Validator\Validation;
use Tests\Support\FixedOwner;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Support\InMemoryReplyRepository;
use Tests\Support\RecordingLetterFeedback;
use Tests\Support\RecordingOutboxRecorder;

/**
 * Тесты контроллера откликов: список, переписка, ручной повтор, пометка плохого письма (TZ 10).
 */
final class ReplyControllerTest extends TestCase
{
    private const REPLY_ID = '018f0000-0000-7000-8000-00000000cccc';

    private InMemoryReplyRepository $replies;

    private RecordingOutboxRecorder $outbox;

    private RecordingLetterFeedback $feedback;

    private ReplyController $controller;

    /**
     * Собирает контроллер с настоящими обработчиками и заготовками границ.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->replies = new InMemoryReplyRepository();
        $this->outbox = new RecordingOutboxRecorder();
        $this->feedback = new RecordingLetterFeedback();

        $readModel = new class implements ReplyReadModelInterface {
            /**
             * Отдаёт страницу с одним откликом и общим числом 25.
             *
             * @param string $userId Владелец
             * @param ReplyListTab $tab Вкладка
             * @param int $page Страница
             * @param int $perPage Размер страницы
             * @return ReplyPage Страница
             */
            #[\Override]
            public function list(string $userId, ReplyListTab $tab, int $page, int $perPage): ReplyPage
            {
                return new ReplyPage([new ReplyListItem('r-1', 'PHP-разработчик', null, 150000, null, ReplyStatus::Invitation, new DateTimeImmutable('2026-12-16T10:00:00+00:00'))], 25);
            }

            /**
             * Отдаёт переписку своего отклика, для чужого — исключение.
             *
             * @param string $userId Владелец
             * @param string $replyId Отклик
             * @return list<ReplyMessageView> Сообщения
             */
            #[\Override]
            public function messages(string $userId, string $replyId): array
            {
                return $replyId === 'r-1'
                    ? [new ReplyMessageView('m-1', 'employer', 'Приглашаем', 'invitation', new DateTimeImmutable('2026-12-16T11:00:00+00:00'))]
                    : throw new OutOfBoundsException('нет такого');
            }
        };

        $this->controller = new ReplyController(
            new FixedOwner(),
            new ListRepliesQueryHandler($readModel),
            new ListReplyMessagesQueryHandler($readModel),
            new RetryReplyHandler($this->replies, $this->outbox, new ImmediateTransactionRunner()),
            new MarkBadLetterHandler($this->replies, $this->feedback),
        );
    }

    /**
     * Список откликов в форме replyDto из TZ с постраничными данными.
     *
     * @return void
     */
    public function testListResponseShape(): void
    {
        $body = $this->decode($this->controller->list(new ReplyListParams(ReplyListTab::Invitation, 2, 10)));

        self::assertSame(2, $body['page']);
        self::assertSame(3, $body['totalPages']);
        self::assertEquals([[
            'id' => 'r-1',
            'vacancyTitle' => 'PHP-разработчик',
            'companyName' => null,
            'salaryFrom' => 150000,
            'salaryTo' => null,
            'status' => 'invitation',
            'sentAt' => '2026-12-16T10:00:00+00:00',
        ]], $body['items']);
    }

    /**
     * Переписка отдаётся в camelCase; чужой отклик — исключение «не найдено».
     *
     * @return void
     */
    public function testMessagesAndForeignReply(): void
    {
        self::assertEquals(
            ['messages' => [['id' => 'm-1', 'fromType' => 'employer', 'text' => 'Приглашаем', 'messageType' => 'invitation', 'receivedAt' => '2026-12-16T11:00:00+00:00']]],
            $this->decode($this->controller->messages('r-1')),
        );

        $this->expectException(OutOfBoundsException::class);
        $this->controller->messages('чужой');
    }

    /**
     * Ручной повтор из «ошибка» возвращает отклик в очередь и записывает событие запуска отправки.
     *
     * @return void
     */
    public function testRetryRequeuesErrorReplyAndWritesEvent(): void
    {
        $this->replies->add($this->reply(ReplyStatus::Error));

        $response = $this->controller->retry(self::REPLY_ID);

        self::assertSame(['status' => 'requeued'], $this->decode($response));
        self::assertSame(ReplyStatus::Queued, $this->replies->getToSend(self::REPLY_ID)->status);
        self::assertSame('letter.generated', $this->outbox->events[0]->topic);
        self::assertSame(self::REPLY_ID, $this->outbox->events[0]->messageKey);
    }

    /**
     * Повтор допустим только из «ошибка» и «предел»: из «отправлен» — 409, событий нет.
     *
     * @return void
     */
    public function testRetryOfSentReplyIsConflict(): void
    {
        $this->replies->add($this->reply(ReplyStatus::Sent));

        $response = $this->controller->retry(self::REPLY_ID);

        self::assertSame(409, $response->getStatusCode());
        self::assertStringContainsString('reply_not_retryable', (string) $response->getContent());
        self::assertSame([], $this->outbox->events);
    }

    /**
     * Чужой отклик нельзя повторить и нельзя пометить: для владельца его нет.
     *
     * @return void
     */
    public function testForeignReplyIsNotFoundForRetryAndMarking(): void
    {
        $this->replies->add($this->reply(ReplyStatus::Error, 'other-owner'));

        try {
            $this->controller->retry(self::REPLY_ID);
            self::fail('Ожидалось исключение «не найдено»');
        } catch (OutOfBoundsException) {
            self::assertSame(ReplyStatus::Error, $this->replies->getToSend(self::REPLY_ID)->status);
        }

        $this->expectException(OutOfBoundsException::class);
        $this->controller->markBadLetter(self::REPLY_ID);
    }

    /**
     * Пометка плохого письма записывает текст письма владельца.
     *
     * @return void
     */
    public function testMarkBadLetterRecordsLetterText(): void
    {
        $this->replies->add($this->reply(ReplyStatus::Sent));

        $response = $this->controller->markBadLetter(self::REPLY_ID);

        self::assertSame(['status' => 'marked'], $this->decode($response));
        self::assertSame([['userId' => FixedOwner::ID, 'replyId' => self::REPLY_ID, 'letterText' => 'Текст письма']], $this->feedback->badLetters);
    }

    /**
     * Параметры списка: страница положительная, размер страницы 1–100.
     *
     * @return void
     */
    public function testListParamsValidation(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        self::assertCount(0, $validator->validate(new ReplyListParams()));
        self::assertGreaterThan(0, count($validator->validate(new ReplyListParams(page: 0))));
        self::assertGreaterThan(0, count($validator->validate(new ReplyListParams(perPage: 0))));
    }

    /**
     * Отклик для тестов.
     *
     * @param ReplyStatus $status Состояние
     * @param string $userId Владелец
     * @return ReplyToSend Отклик
     */
    private function reply(ReplyStatus $status, string $userId = FixedOwner::ID): ReplyToSend
    {
        return new ReplyToSend(self::REPLY_ID, $userId, $status, new DateTimeImmutable('2026-12-16T10:00:00+00:00'), 'Текст письма', 'https://hh.ru/vacancy/1', null);
    }

    /**
     * Разбирает JSON-ответ.
     *
     * @param JsonResponse $response Ответ
     * @return array<string, mixed> Тело ответа
     */
    private function decode(JsonResponse $response): array
    {
        /** @var array<string, mixed> $body */
        $body = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);

        return $body;
    }
}
