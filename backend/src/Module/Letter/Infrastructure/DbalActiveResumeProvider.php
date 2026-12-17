<?php

declare(strict_types=1);

namespace App\Module\Letter\Infrastructure;

use App\Module\Letter\Application\ActiveResume;
use App\Module\Letter\Application\ActiveResumeProviderInterface;
use App\Module\Letter\Application\NoActiveResumeException;
use App\Shared\Infrastructure\Persistence\TypedRow;
use Doctrine\DBAL\Connection;
use UnexpectedValueException;

/**
 * Читает активное резюме из таблицы resumes.
 *
 * Содержимое резюме лежит в JSONB без жёсткой схемы (его заполняет синхронизация с hh.ru): если в нём есть строковое
 * поле «text», оно и есть текст для модели, иначе модели отдаётся весь JSON как есть — модель читает его без потерь.
 */
final class DbalActiveResumeProvider implements ActiveResumeProviderInterface
{
    /**
     * @param Connection $connection Подключение к базе
     */
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Берёт самое свежее активное резюме владельца.
     *
     * @param string $userId UUID владельца
     * @return ActiveResume Резюме с текстом для модели
     * @throws NoActiveResumeException Если активных резюме нет
     * @throws UnexpectedValueException Если содержимое резюме не JSON
     */
    #[\Override]
    public function activeResumeFor(string $userId): ActiveResume
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, title, content_json FROM resumes WHERE user_id = :userId AND is_active ORDER BY created_at DESC, id DESC LIMIT 1',
            ['userId' => $userId],
        );
        if ($row === false) {
            throw new NoActiveResumeException($userId);
        }

        $resumeRow = new TypedRow($row);

        return new ActiveResume(
            $resumeRow->string('id'),
            $resumeRow->string('title') . "\n\n" . $this->resumeBody($resumeRow->string('content_json')),
        );
    }

    /**
     * Достаёт из JSON резюме текст для модели.
     *
     * @param string $contentJson Содержимое резюме
     * @return string Поле «text», если оно строка, иначе JSON целиком
     * @throws UnexpectedValueException Если строка не JSON
     */
    private function resumeBody(string $contentJson): string
    {
        try {
            $resumeContent = json_decode($contentJson, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new UnexpectedValueException('Содержимое резюме не JSON');
        }

        if (is_array($resumeContent) && is_string($resumeContent['text'] ?? null)) {
            return $resumeContent['text'];
        }

        return json_encode($resumeContent, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
