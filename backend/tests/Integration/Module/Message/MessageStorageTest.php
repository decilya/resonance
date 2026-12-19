<?php

declare(strict_types=1);

namespace Tests\Integration\Module\Message;

use App\Module\Message\Domain\IncomingMessage;
use App\Module\Message\Domain\MessageSender;
use App\Module\Message\Domain\MessageType;
use App\Module\Message\Infrastructure\DoctrineMessageRepository;
use App\Module\Reply\Domain\ReplyStatus;
use App\Module\Reply\Infrastructure\DoctrineConversationReplies;
use App\Module\Reply\Infrastructure\DoctrineReplyQueue;
use App\Module\Reply\Infrastructure\DoctrineReplyRepository;
use App\Module\Vacancy\Infrastructure\DoctrineVacancyRepository;
use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;
use Tests\Integration\IntegrationTestCase;
use Tests\Support\VacancyFactory;

/**
 * Интеграционные тесты хранилища сообщений и списка откликов под наблюдением (TZ 8.8.1–8.8.2, 5.3).
 */
final class MessageStorageTest extends IntegrationTestCase
{
    private string $replyId;

    private string $userId;

    /**
     * Создаёт отправленный отклик с номером переписки.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->userId = $this->insertUser();
        $resumeId = Uuid::v7()->toRfc4122();
        $this->connection->insert('resumes', ['id' => $resumeId, 'user_id' => $this->userId, 'title' => 'PHP', 'content_json' => '{}']);
        $vacancy = VacancyFactory::create('ms-' . bin2hex(random_bytes(4)));
        (new DoctrineVacancyRepository($this->connection))->insertIfNew($vacancy);
        $this->replyId = (new DoctrineReplyQueue($this->connection))->enqueue($this->userId, $resumeId, $vacancy->id, 'Письмо')->replyId;
        (new DoctrineReplyRepository($this->connection))->markSent($this->replyId, 'neg-' . bin2hex(random_bytes(3)), new DateTimeImmutable('2026-12-16T10:00:00+00:00'));
    }

    /**
     * То же сообщение (отклик и номер на hh.ru) второй раз не вставляется.
     *
     * @return void
     */
    public function testSameHhMessageIsInsertedOnce(): void
    {
        $repository = new DoctrineMessageRepository($this->connection);

        $first = $repository->insertIfNew($this->message('hh-m1'));
        $second = $repository->insertIfNew($this->message('hh-m1'));
        $third = $repository->insertIfNew($this->message('hh-m2'));

        self::assertTrue($first);
        self::assertFalse($second);
        self::assertTrue($third);
        self::assertSame(2, $this->fetchInteger("SELECT COUNT(*) FROM messages WHERE reply_id = '" . $this->replyId . "'"));
    }

    /**
     * Под наблюдением — отправленные отклики (с номером вакансии на hh.ru для поиска чата); смена состояния не трогает отказанные.
     *
     * @return void
     */
    public function testTrackedRepliesAndStatusMove(): void
    {
        $conversations = new DoctrineConversationReplies($this->connection);

        $tracked = array_values(array_filter(
            $conversations->findRepliesToPoll(),
            fn ($trackedReply): bool => $trackedReply->replyId === $this->replyId,
        ));
        self::assertCount(1, $tracked);
        self::assertSame($this->userId, $tracked[0]->userId);
        self::assertStringStartsWith('https://hh.ru/vacancy/', $tracked[0]->vacancyUrl);
        self::assertNotSame('', $tracked[0]->hhVacancyId);

        $conversations->moveTo($this->replyId, ReplyStatus::Invitation);
        self::assertSame('invitation', $this->fetchText("SELECT status FROM replies WHERE id = '" . $this->replyId . "'"));

        $conversations->moveTo($this->replyId, ReplyStatus::Rejected);
        $conversations->moveTo($this->replyId, ReplyStatus::Writing);
        self::assertSame('rejected', $this->fetchText("SELECT status FROM replies WHERE id = '" . $this->replyId . "'"), 'после отказа состояние не откатывается к «пишут»');
    }

    /**
     * Сообщение для проверки.
     *
     * @param string $hhMessageId Номер сообщения на hh.ru
     * @return IncomingMessage Сообщение
     */
    private function message(string $hhMessageId): IncomingMessage
    {
        return new IncomingMessage(Uuid::v7()->toRfc4122(), $this->replyId, $hhMessageId, MessageSender::Employer, 'Текст', MessageType::Question, new DateTimeImmutable('2026-12-16T10:00:00+00:00'));
    }
}
