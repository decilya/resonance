<?php

declare(strict_types=1);

namespace Tests\Integration\Module\Reply;

use App\Module\Reply\Domain\LimitReason;
use App\Module\Reply\Domain\ReplyStatus;
use App\Module\Reply\Infrastructure\DoctrineReplyQueue;
use App\Module\Reply\Infrastructure\DoctrineReplyRepository;
use App\Module\Vacancy\Infrastructure\DoctrineVacancyRepository;
use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;
use Tests\Integration\IntegrationTestCase;
use Tests\Support\VacancyFactory;

/**
 * Интеграционные тесты хранилища откликов против PostgreSQL:
 * постановка в очередь идемпотентна по паре «пользователь и вакансия», состояния меняются атомарно (TZ 5.3).
 */
final class DoctrineReplyRepositoryTest extends IntegrationTestCase
{
    private DoctrineReplyQueue $queue;

    private DoctrineReplyRepository $replies;

    private string $userId;

    private string $resumeId;

    private string $vacancyId;

    /**
     * Создаёт владельца, резюме и вакансию — всё, на что ссылается отклик.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->queue = new DoctrineReplyQueue($this->connection);
        $this->replies = new DoctrineReplyRepository($this->connection);
        $this->userId = $this->insertUser();
        $this->resumeId = Uuid::v7()->toRfc4122();
        $this->connection->insert('resumes', [
            'id' => $this->resumeId,
            'user_id' => $this->userId,
            'hh_resume_id' => '9f3a',
            'title' => 'PHP',
            'content_json' => '{}',
        ]);
        $vacancy = VacancyFactory::create('rp-' . bin2hex(random_bytes(4)));
        (new DoctrineVacancyRepository($this->connection))->insertIfNew($vacancy);
        $this->vacancyId = $vacancy->id;
    }

    /**
     * Повторная постановка той же пары возвращает тот же отклик и не создаёт второго.
     *
     * @return void
     */
    public function testEnqueueIsIdempotentPerUserAndVacancy(): void
    {
        $first = $this->queue->enqueue($this->userId, $this->resumeId, $this->vacancyId, 'Письмо');
        $second = $this->queue->enqueue($this->userId, $this->resumeId, $this->vacancyId, 'Другое письмо');
        $firstReplyId = $first->replyId;

        self::assertSame($firstReplyId, $second->replyId);
        self::assertTrue($first->wasCreated);
        self::assertFalse($second->wasCreated);
        self::assertSame(1, $this->fetchInteger("SELECT COUNT(*) FROM replies WHERE user_id = '" . $this->userId . "'"));
        self::assertSame('Письмо', $this->fetchText("SELECT cover_letter_text FROM replies WHERE id = '" . $firstReplyId . "'"));
    }

    /**
     * Отклик для отправки собирается из отклика, вакансии и резюме.
     *
     * @return void
     */
    public function testGetToSendJoinsVacancyUrlAndHhResume(): void
    {
        $replyId = $this->queue->enqueue($this->userId, $this->resumeId, $this->vacancyId, 'Письмо')->replyId;

        $reply = $this->replies->getToSend($replyId);

        self::assertSame(ReplyStatus::Queued, $reply->status);
        self::assertSame($this->userId, $reply->userId);
        self::assertSame('Письмо', $reply->letterText);
        self::assertStringStartsWith('https://hh.ru/vacancy/', $reply->vacancyUrl);
        self::assertSame('9f3a', $reply->hhResumeId);
    }

    /**
     * Пометка «отправлен» сохраняет номер переписки и время; отправленный отклик не перезаписывается второй пометкой.
     *
     * @return void
     */
    public function testMarkSentStoresNegotiationAndIsNotOverwritten(): void
    {
        $replyId = $this->queue->enqueue($this->userId, $this->resumeId, $this->vacancyId, 'Письмо')->replyId;

        $this->replies->markSent($replyId, 'neg-1', new DateTimeImmutable('2026-12-16T10:00:00+00:00'));
        $this->replies->markSent($replyId, 'neg-2', new DateTimeImmutable('2026-12-16T11:00:00+00:00'));

        self::assertSame('sent', $this->fetchText("SELECT status FROM replies WHERE id = '" . $replyId . "'"));
        self::assertSame('neg-1', $this->fetchText("SELECT hh_negotiation_id FROM replies WHERE id = '" . $replyId . "'"));
    }

    /**
     * Смена состояния записывает ошибку; сдвиг доступности касается только откликов в очереди.
     *
     * @return void
     */
    public function testMarkStatusAndDelayQueued(): void
    {
        $replyId = $this->queue->enqueue($this->userId, $this->resumeId, $this->vacancyId, 'Письмо')->replyId;

        $this->replies->delayQueuedUntil($this->userId, new DateTimeImmutable('2030-01-01T00:00:00+00:00'));
        self::assertStringStartsWith('2030-01-01', $this->fetchText("SELECT available_at FROM replies WHERE id = '" . $replyId . "'"));

        $this->replies->markStatus($replyId, ReplyStatus::Error, 'капча');
        self::assertSame('error', $this->fetchText("SELECT status FROM replies WHERE id = '" . $replyId . "'"));
        self::assertSame('капча', $this->fetchText("SELECT error_message FROM replies WHERE id = '" . $replyId . "'"));
    }

    /**
     * Предел сохраняется с причиной и сроком; ручной повтор их очищает.
     *
     * @return void
     */
    public function testLimitReasonAndUntilAreStoredAndClearedOnRequeue(): void
    {
        $replyId = $this->queue->enqueue($this->userId, $this->resumeId, $this->vacancyId, 'Письмо')->replyId;

        $this->replies->markLimited($replyId, LimitReason::HhLimit, new DateTimeImmutable('2030-01-01T10:00:00+00:00'));
        self::assertSame('limit', $this->fetchText("SELECT status FROM replies WHERE id = '" . $replyId . "'"));
        self::assertSame('hh_limit', $this->fetchText("SELECT limit_reason FROM replies WHERE id = '" . $replyId . "'"));
        self::assertStringStartsWith('2030-01-01', $this->fetchText("SELECT limit_until FROM replies WHERE id = '" . $replyId . "'"));

        $this->replies->requeue($replyId);
        self::assertSame('queued', $this->fetchText("SELECT status FROM replies WHERE id = '" . $replyId . "'"));
        self::assertSame(0, $this->fetchInteger("SELECT COUNT(*) FROM replies WHERE id = '" . $replyId . "' AND (limit_reason IS NOT NULL OR limit_until IS NOT NULL)"));
    }
}
