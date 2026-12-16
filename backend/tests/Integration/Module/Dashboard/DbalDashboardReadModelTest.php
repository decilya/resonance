<?php

declare(strict_types=1);

namespace Tests\Integration\Module\Dashboard;

use App\Module\Dashboard\Infrastructure\DbalDashboardReadModel;
use App\Module\Filter\Domain\VacancyEvaluation;
use App\Module\Filter\Infrastructure\DoctrineVacancyEvaluationRepository;
use App\Module\Vacancy\Infrastructure\DoctrineVacancyRepository;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\Uid\Uuid;
use Tests\Integration\IntegrationTestCase;
use Tests\Support\VacancyFactory;

/**
 * Интеграционные тесты запросов сводки к таблицам откликов, оценок и сообщений (TZ 8.9.5).
 */
final class DbalDashboardReadModelTest extends IntegrationTestCase
{
    private string $userId;

    private DbalDashboardReadModel $readModel;

    /**
     * Создаёт владельца и модель чтения.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->userId = $this->insertUser();
        $this->readModel = new DbalDashboardReadModel($this->connection);
    }

    /**
     * Отправки, приглашения и итоги считаются по таблицам; чужие данные не попадают.
     *
     * @return void
     */
    public function testCountsSentAndInvitationsPerOwner(): void
    {
        $first = $this->createReply($this->userId, 'sent', '2026-12-16 10:00:00+03');
        $this->createReply($this->userId, 'sent', '2026-12-15 10:00:00+03');
        $this->createReply($this->insertUser(), 'sent', '2026-12-16 11:00:00+03');
        $this->connection->insert('messages', [
            'id' => Uuid::v7()->toRfc4122(),
            'reply_id' => $first,
            'hh_message_id' => 'm1',
            'from_type' => 'employer',
            'text' => 'Приглашаем',
            'message_type' => 'invitation',
            'received_at' => '2026-12-16 12:00:00+03',
        ]);
        $moscow = new DateTimeZone('Europe/Moscow');
        $dayStart = new DateTimeImmutable('2026-12-16 00:00:00', $moscow);
        $dayEnd = new DateTimeImmutable('2026-12-17 00:00:00', $moscow);

        self::assertSame(1, $this->readModel->countSent($this->userId, $dayStart, $dayEnd));
        self::assertSame(1, $this->readModel->countInvitations($this->userId, $dayStart, $dayEnd));
        self::assertSame(2, $this->readModel->countTotalSent($this->userId));
        self::assertSame(1, $this->readModel->countTotalInvitations($this->userId));
        self::assertSame(2, $this->readModel->countSentSince($this->userId, new DateTimeImmutable('2026-12-15 00:00:00', $moscow)));
    }

    /**
     * Отсев делится на правила и модель; причины по правилам берутся из префикса «имя: причина».
     *
     * @return void
     */
    public function testRejectionCountsAndReasons(): void
    {
        $evaluations = new DoctrineVacancyEvaluationRepository($this->connection);
        $vacancies = new DoctrineVacancyRepository($this->connection);
        $reasons = [
            [false, 'stop_word: Стоп-слово «x»', null],
            [false, 'stop_word: Стоп-слово «y»', null],
            [false, 'city: Город «Омск»', null],
            [true, null, false],
            [true, null, true],
        ];
        foreach ($reasons as [$hardPassed, $hardReason, $aiMatch]) {
            $vacancy = VacancyFactory::create('dash-' . bin2hex(random_bytes(4)));
            $vacancies->insertIfNew($vacancy);
            $evaluations->insertIfNew(new VacancyEvaluation(Uuid::v7()->toRfc4122(), $vacancy->id, $this->userId, $hardPassed, $hardReason, $aiMatch, $aiMatch === null ? null : 50, $aiMatch === null ? null : 'причина'));
        }
        $from = new DateTimeImmutable('-1 hour');
        $to = new DateTimeImmutable('+1 hour');

        self::assertSame(3, $this->readModel->countRejectedByRules($this->userId, $from, $to));
        self::assertSame(1, $this->readModel->countRejectedByModel($this->userId, $from, $to));

        $reasonCounts = [];
        foreach ($this->readModel->rejectionReasonCounts($this->userId, $from, $to) as $reasonCount) {
            $reasonCounts[$reasonCount->reason] = $reasonCount->count;
        }
        self::assertEquals(['stop_word' => 2, 'city' => 1, 'ai_filter' => 1], $reasonCounts);
    }

    /**
     * Отправки по дням группируются по московским суткам.
     *
     * @return void
     */
    public function testSentPerDayUsesMoscowDays(): void
    {
        // 23:30 UTC 15 декабря — это уже 02:30 16 декабря по Москве.
        $this->createReply($this->userId, 'sent', '2026-12-15 23:30:00+00');
        $this->createReply($this->userId, 'sent', '2026-12-16 09:00:00+03');
        $moscow = new DateTimeZone('Europe/Moscow');

        $perDay = $this->readModel->sentPerDay(
            $this->userId,
            new DateTimeImmutable('2026-12-15 00:00:00', $moscow),
            new DateTimeImmutable('2026-12-17 00:00:00', $moscow),
        );

        self::assertCount(1, $perDay);
        self::assertSame('2026-12-16', $perDay[0]->date);
        self::assertSame(2, $perDay[0]->count);
    }

    /**
     * Создаёт отклик владельца в указанном состоянии и с временем отправки.
     *
     * @param string $userId Владелец
     * @param string $status Состояние
     * @param string $sentAt Время отправки в формате PostgreSQL
     * @return string UUID отклика
     */
    private function createReply(string $userId, string $status, string $sentAt): string
    {
        $resumeId = Uuid::v7()->toRfc4122();
        $this->connection->insert('resumes', ['id' => $resumeId, 'user_id' => $userId, 'title' => 'PHP', 'content_json' => '{}']);
        $vacancy = VacancyFactory::create('dash-' . bin2hex(random_bytes(4)));
        (new DoctrineVacancyRepository($this->connection))->insertIfNew($vacancy);
        $replyId = Uuid::v7()->toRfc4122();
        $this->connection->insert('replies', [
            'id' => $replyId,
            'user_id' => $userId,
            'resume_id' => $resumeId,
            'vacancy_id' => $vacancy->id,
            'cover_letter_text' => 'Письмо',
            'status' => $status,
            'sent_at' => $sentAt,
        ]);

        return $replyId;
    }
}
