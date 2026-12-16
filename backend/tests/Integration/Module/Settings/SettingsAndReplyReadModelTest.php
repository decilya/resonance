<?php

declare(strict_types=1);

namespace Tests\Integration\Module\Settings;

use App\Module\Filter\Domain\FilterSettings;
use App\Module\Filter\Infrastructure\DoctrineFilterSettingsRepository;
use App\Module\Letter\Domain\LetterSettings;
use App\Module\Letter\Domain\LetterTone;
use App\Module\Letter\Infrastructure\DoctrineLetterSettingsRepository;
use App\Module\Reply\Application\ReplyListTab;
use App\Module\Reply\Domain\PacingSettings;
use App\Module\Reply\Domain\ReplyStatus;
use App\Module\Reply\Infrastructure\DbalReplyReadModel;
use App\Module\Reply\Infrastructure\DoctrineLetterFeedbackRepository;
use App\Module\Reply\Infrastructure\DoctrinePacingSettingsRepository;
use App\Module\Reply\Infrastructure\DoctrineReplyQueue;
use App\Module\Reply\Infrastructure\DoctrineReplyRepository;
use App\Module\Vacancy\Infrastructure\DoctrineVacancyRepository;
use DateTimeImmutable;
use OutOfBoundsException;
use Symfony\Component\Uid\Uuid;
use Tests\Integration\IntegrationTestCase;
use Tests\Support\VacancyFactory;

/**
 * Интеграционные тесты хранилищ настроек (общая таблица user_settings) и чтения откликов против PostgreSQL.
 */
final class SettingsAndReplyReadModelTest extends IntegrationTestCase
{
    /**
     * Без сохранённых настроек — значения по умолчанию; сохранение одной группы не затирает другие.
     *
     * @return void
     */
    public function testSettingsGroupsAreIndependentInSharedTable(): void
    {
        $userId = $this->insertUser();
        $filters = new DoctrineFilterSettingsRepository($this->connection);
        $letters = new DoctrineLetterSettingsRepository($this->connection);
        $pacing = new DoctrinePacingSettingsRepository($this->connection);

        self::assertNull($filters->get($userId)->minSalary);
        self::assertSame('qwen2.5:14b-instruct-q4_K_M', $letters->get($userId)->model);
        self::assertSame(30, $pacing->get($userId)->minGapSeconds);

        $filters->save($userId, new FilterSettings(90000, false, ['Москва'], ['remote'], ['full'], ['стартап'], ['ООО Ромашка'], false, 'Ищу Symfony'));
        $letters->save($userId, new LetterSettings('Пиши коротко', 'Упомяни Kafka', LetterTone::Friendly, 'Telegram: @me', 'qwen2.5:7b'));
        $pacing->save($userId, new PacingSettings(45, 300, false));

        $storedFilters = $filters->get($userId);
        self::assertSame(90000, $storedFilters->minSalary);
        self::assertFalse($storedFilters->allowUnspecifiedSalary);
        self::assertSame(['Москва'], $storedFilters->cities);
        self::assertSame(['стартап'], $storedFilters->stopWords);
        self::assertFalse($storedFilters->aiFilterEnabled);
        self::assertSame('Ищу Symfony', $storedFilters->aiFilterPrompt);

        $storedLetter = $letters->get($userId);
        self::assertSame('Пиши коротко', $storedLetter->systemPrompt);
        self::assertSame(LetterTone::Friendly, $storedLetter->tone);
        self::assertSame('Telegram: @me', $storedLetter->contacts);

        $storedPacing = $pacing->get($userId);
        self::assertSame([45, 300, false], [$storedPacing->minGapSeconds, $storedPacing->maxGapSeconds, $storedPacing->nightPauseEnabled]);
        self::assertSame(1, $this->fetchInteger("SELECT COUNT(*) FROM user_settings WHERE user_id = '" . $userId . "'"));

        // Повторное сохранение отбора не трогает письма и распределение.
        $filters->save($userId, new FilterSettings(null, true, [], [], [], [], [], true, ''));
        self::assertSame('Пиши коротко', $letters->get($userId)->systemPrompt);
        self::assertSame(45, $pacing->get($userId)->minGapSeconds);
        self::assertNull($filters->get($userId)->minSalary);
    }

    /**
     * Список откликов: вкладки фильтруют по состоянию, у чужого владельца пусто, постраничная выдача работает.
     *
     * @return void
     */
    public function testReplyListTabsAndOwnership(): void
    {
        $userId = $this->insertUser();
        $first = $this->createReply($userId, 'sent');
        $second = $this->createReply($userId, 'sent');
        $this->connection->executeStatement("UPDATE replies SET status = 'invitation' WHERE id = :id", ['id' => $second]);
        $readModel = new DbalReplyReadModel($this->connection);

        self::assertSame(2, $readModel->list($userId, ReplyListTab::All, 1, 20)->total);
        $invitations = $readModel->list($userId, ReplyListTab::Invitation, 1, 20);
        self::assertSame(1, $invitations->total);
        self::assertSame(ReplyStatus::Invitation, $invitations->items[0]->status);
        self::assertSame(0, $readModel->list($userId, ReplyListTab::Rejected, 1, 20)->total);
        self::assertSame(0, $readModel->list($this->insertUser(), ReplyListTab::All, 1, 20)->total);
        self::assertCount(1, $readModel->list($userId, ReplyListTab::All, 2, 1)->items);
        self::assertNotSame($first, $second);
    }

    /**
     * Переписка отдаётся владельцу отклика; чужому — исключение «не найдено».
     *
     * @return void
     */
    public function testMessagesAreOwnerScoped(): void
    {
        $userId = $this->insertUser();
        $replyId = $this->createReply($userId, 'sent');
        $this->connection->insert('messages', [
            'id' => Uuid::v7()->toRfc4122(),
            'reply_id' => $replyId,
            'hh_message_id' => 'm1',
            'from_type' => 'employer',
            'text' => 'Приглашаем',
            'message_type' => 'invitation',
        ]);
        $readModel = new DbalReplyReadModel($this->connection);

        $messages = $readModel->messages($userId, $replyId);
        self::assertCount(1, $messages);
        self::assertSame('Приглашаем', $messages[0]->text);

        $this->expectException(OutOfBoundsException::class);
        $readModel->messages($this->insertUser(), $replyId);
    }

    /**
     * Ручной повтор возвращает в очередь только «ошибку» и «предел»; пометка плохого письма попадает в таблицу эталонов (повтор ничего не меняет).
     *
     * @return void
     */
    public function testRequeueAndBadLetterFeedback(): void
    {
        $userId = $this->insertUser();
        $failedReply = $this->createReply($userId, 'error');
        $sentReply = $this->createReply($userId, 'sent');
        $replies = new DoctrineReplyRepository($this->connection);

        $replies->requeue($failedReply);
        $replies->requeue($sentReply);
        self::assertSame('queued', $this->fetchText("SELECT status FROM replies WHERE id = '" . $failedReply . "'"));
        self::assertSame('sent', $this->fetchText("SELECT status FROM replies WHERE id = '" . $sentReply . "'"));

        $feedback = new DoctrineLetterFeedbackRepository($this->connection);
        $feedback->recordBadLetter($userId, $sentReply, 'Плохое письмо');
        $feedback->recordBadLetter($userId, $sentReply, 'Другой текст');
        self::assertSame('Плохое письмо', $this->fetchText("SELECT letter_text FROM letter_reference_samples WHERE reply_id = '" . $sentReply . "'"));
        self::assertSame(1, $this->fetchInteger("SELECT COUNT(*) FROM letter_reference_samples WHERE reply_id = '" . $sentReply . "'"));
    }

    /**
     * Создаёт отклик владельца в состоянии с временем отправки.
     *
     * @param string $userId Владелец
     * @param string $status Состояние
     * @return string UUID отклика
     */
    private function createReply(string $userId, string $status): string
    {
        $resumeId = Uuid::v7()->toRfc4122();
        $this->connection->insert('resumes', ['id' => $resumeId, 'user_id' => $userId, 'title' => 'PHP', 'content_json' => '{}']);
        $vacancy = VacancyFactory::create('ui-' . bin2hex(random_bytes(4)));
        (new DoctrineVacancyRepository($this->connection))->insertIfNew($vacancy);
        $replyId = (new DoctrineReplyQueue($this->connection))->enqueue($userId, $resumeId, $vacancy->id, 'Письмо')->replyId;
        $this->connection->executeStatement(
            'UPDATE replies SET status = :status, sent_at = :sentAt WHERE id = :id',
            ['status' => $status, 'sentAt' => (new DateTimeImmutable())->format('Y-m-d H:i:sP'), 'id' => $replyId],
        );

        return $replyId;
    }
}
