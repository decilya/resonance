<?php

declare(strict_types=1);

namespace Tests\Integration\Module\Letter;

use App\Module\Letter\Application\NoActiveResumeException;
use App\Module\Letter\Infrastructure\DbalActiveResumeProvider;
use Symfony\Component\Uid\Uuid;
use Tests\Integration\IntegrationTestCase;

/**
 * Интеграционные тесты поставщика активного резюме против настоящего PostgreSQL.
 */
final class DbalActiveResumeProviderTest extends IntegrationTestCase
{
    private DbalActiveResumeProvider $provider;

    /**
     * Создаёт поставщика поверх настоящего подключения.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->provider = new DbalActiveResumeProvider($this->connection);
    }

    /**
     * Берётся самое свежее из активных резюме; неактивное пропускается; текст — поле «text» вместе с названием.
     *
     * @return void
     */
    public function testLatestActiveResumeIsReturnedWithTitleAndText(): void
    {
        $userId = $this->insertUser();
        $this->insertResume($userId, 'Старое', '{"text":"старое содержимое"}', true, '2026-12-01 10:00:00+00');
        $latestId = $this->insertResume($userId, 'PHP-разработчик', '{"text":"Пять лет PHP и Symfony"}', true, '2026-12-10 10:00:00+00');
        $this->insertResume($userId, 'Выключенное', '{"text":"не берём"}', false, '2026-12-15 10:00:00+00');

        $resume = $this->provider->activeResumeFor($userId);

        self::assertSame($latestId, $resume->resumeId);
        self::assertSame("PHP-разработчик\n\nПять лет PHP и Symfony", $resume->text);
    }

    /**
     * Без поля «text» модели отдаётся весь JSON резюме, кириллица не экранируется.
     *
     * @return void
     */
    public function testResumeWithoutTextFieldIsPassedAsJson(): void
    {
        $userId = $this->insertUser();
        $this->insertResume($userId, 'Резюме', '{"skills":["PHP","Kafka"],"about":"Опыт"}', true, '2026-12-10 10:00:00+00');

        $resume = $this->provider->activeResumeFor($userId);

        self::assertStringContainsString('"about": "Опыт"', $resume->text);
        self::assertStringContainsString('"Kafka"', $resume->text);
    }

    /**
     * Без активных резюме — исключение, а не пустое резюме.
     *
     * @return void
     */
    public function testNoActiveResumeThrows(): void
    {
        $userId = $this->insertUser();
        $this->insertResume($userId, 'Выключенное', '{"text":"x"}', false, '2026-12-15 10:00:00+00');

        $this->expectException(NoActiveResumeException::class);

        $this->provider->activeResumeFor($userId);
    }

    /**
     * Вставляет резюме.
     *
     * @param string $userId Владелец
     * @param string $title Название
     * @param string $contentJson Содержимое
     * @param bool $isActive Активно ли
     * @param string $createdAt Момент создания
     * @return string UUID резюме
     */
    private function insertResume(string $userId, string $title, string $contentJson, bool $isActive, string $createdAt): string
    {
        $resumeId = Uuid::v7()->toRfc4122();
        $this->connection->executeStatement(
            'INSERT INTO resumes (id, user_id, title, content_json, is_active, created_at) VALUES (:id, :userId, :title, :content::jsonb, :isActive, :createdAt)',
            ['id' => $resumeId, 'userId' => $userId, 'title' => $title, 'content' => $contentJson, 'isActive' => $isActive, 'createdAt' => $createdAt],
            ['isActive' => \Doctrine\DBAL\ParameterType::BOOLEAN],
        );

        return $resumeId;
    }
}
