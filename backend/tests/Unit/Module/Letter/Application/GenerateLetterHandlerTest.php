<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Letter\Application;

use App\Module\Letter\Application\GenerateLetterCommand;
use App\Module\Letter\Application\GenerateLetterHandler;
use App\Module\Letter\Application\LetterRejectedException;
use App\Module\Letter\Domain\LetterSettings;
use App\Module\Letter\Domain\LetterTone;
use App\Module\Letter\Domain\LetterValidator;
use App\Module\Letter\Domain\PromptBuilder;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Tests\Support\FakeLlmProvider;
use Tests\Support\FakeReplyQueue;
use Tests\Support\ImmediateTransactionRunner;
use Tests\Support\RecordingOutboxRecorder;
use Tests\Support\VacancyFactory;

/**
 * Тесты обработчика генерации письма (TZ 8.6).
 *
 * Модель — заготовка с очередью ответов; валидатор и сборщик задания — настоящие.
 */
final class GenerateLetterHandlerTest extends TestCase
{
    private const string GOOD_LETTER = 'Пять лет пишу на PHP и Symfony. Делал высоконагруженные API с PostgreSQL и Kafka. Ваш стек совпадает с моим опытом.';

    private const string BAD_LETTER = 'Пять лет пишу на PHP и Symfony. Делал высоконагруженные API с PostgreSQL и Kafka. Буду рад обсудить детали. С уважением.';

    private FakeReplyQueue $replyQueue;

    private RecordingOutboxRecorder $outbox;

    /**
     * Готовит очередь откликов и записывающего событий.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $this->replyQueue = new FakeReplyQueue();
        $this->outbox = new RecordingOutboxRecorder();
    }

    /**
     * Хорошее письмо с первой попытки: отклик поставлен в очередь, контакты дописаны отдельной строкой,
     * событие «письмо готово» записано с номером отклика в ключе.
     *
     * @return void
     */
    public function testGoodLetterIsQueuedWithContactsAndEvent(): void
    {
        $model = new FakeLlmProvider('ollama', [self::GOOD_LETTER]);

        $result = $this->createHandler($model)->generateLetter($this->command(contacts: 'Telegram: @candidate'));

        self::assertSame(1, $result->attemptCount);
        self::assertSame(self::GOOD_LETTER . "\n\nTelegram: @candidate", $result->letterText);
        self::assertCount(1, $this->replyQueue->queuedReplies);
        self::assertSame($result->letterText, $this->replyQueue->queuedReplies[0]['letterText']);
        self::assertSame('letter.generated', $this->outbox->events[0]->topic);
        self::assertSame($result->replyId, $this->outbox->events[0]->messageKey);
    }

    /**
     * Контакты владельца не передаются модели (TZ 8.6.2).
     *
     * @return void
     */
    public function testContactsAreNeverSentToModel(): void
    {
        $model = new FakeLlmProvider('ollama', [self::GOOD_LETTER]);

        $this->createHandler($model)->generateLetter($this->command(contacts: 'Telegram: @secret_contact'));

        $sentText = $model->receivedRequests[0]->systemPrompt . $model->receivedRequests[0]->userPrompt;
        self::assertStringNotContainsString('@secret_contact', $sentText);
    }

    /**
     * Плохое письмо перегенерируется с замечаниями; вторая попытка успешна.
     *
     * @return void
     */
    public function testBadLetterIsRegeneratedWithRemarks(): void
    {
        $model = new FakeLlmProvider('ollama', [self::BAD_LETTER, self::GOOD_LETTER]);

        $result = $this->createHandler($model)->generateLetter($this->command());

        self::assertSame(2, $result->attemptCount);
        self::assertCount(2, $model->receivedRequests);
        self::assertStringContainsString('Запрещённый оборот', $model->receivedRequests[1]->userPrompt);
        self::assertSame(self::GOOD_LETTER, $result->letterText);
    }

    /**
     * После трёх неудачных проверок (основная и две повторные) — исключение, отклик не создаётся.
     *
     * @return void
     */
    public function testGivesUpAfterTwoRetries(): void
    {
        $model = new FakeLlmProvider('ollama', [self::BAD_LETTER]);

        try {
            $this->createHandler($model)->generateLetter($this->command());
            self::fail('Ожидалось LetterRejectedException');
        } catch (LetterRejectedException $rejected) {
            self::assertNotSame([], $rejected->violations);
        }

        self::assertCount(3, $model->receivedRequests);
        self::assertSame([], $this->replyQueue->queuedReplies);
        self::assertSame([], $this->outbox->events);
    }

    /**
     * Кодовое слово из вакансии обязано оказаться в письме; иначе письмо отвергается.
     *
     * @return void
     */
    public function testCodeWordIsRequiredInLetter(): void
    {
        $model = new FakeLlmProvider('ollama', [self::GOOD_LETTER, self::GOOD_LETTER . ' Радуга.']);

        $result = $this->createHandler($model)->generateLetter($this->command(codeWord: 'Радуга'));

        self::assertSame(2, $result->attemptCount);
        self::assertStringContainsString('Радуга', $result->letterText);
    }

    /**
     * Повторная доставка того же задания: отклик для пары «владелец и вакансия» уже есть — второго события нет.
     *
     * @return void
     */
    public function testRepeatedDeliveryDoesNotWriteSecondEvent(): void
    {
        $handler = $this->createHandler(new FakeLlmProvider('ollama', [self::GOOD_LETTER]));
        $command = $this->command();

        $first = $handler->generateLetter($command);
        $second = $handler->generateLetter($command);

        self::assertFalse($first->wasAlreadyQueued);
        self::assertTrue($second->wasAlreadyQueued);
        self::assertSame($first->replyId, $second->replyId);
        self::assertCount(1, $this->replyQueue->queuedReplies);
        self::assertCount(1, $this->outbox->events);
    }

    /**
     * Собирает обработчик с заданной моделью.
     *
     * @param FakeLlmProvider $model Заготовка модели
     * @return GenerateLetterHandler Обработчик для проверки
     */
    private function createHandler(FakeLlmProvider $model): GenerateLetterHandler
    {
        return new GenerateLetterHandler(
            $model,
            new PromptBuilder(),
            new LetterValidator(),
            $this->replyQueue,
            $this->outbox,
            new ImmediateTransactionRunner(),
            new NullLogger(),
        );
    }

    /**
     * Собирает задание на генерацию.
     *
     * @param string $contacts Контакты владельца
     * @param string|null $codeWord Кодовое слово вакансии
     * @return GenerateLetterCommand Задание
     */
    private function command(string $contacts = '', ?string $codeWord = null): GenerateLetterCommand
    {
        return new GenerateLetterCommand(
            '018f0000-0000-7000-8000-00000000aaaa',
            '018f0000-0000-7000-8000-00000000bbbb',
            'Пять лет PHP, Symfony, Kafka',
            VacancyFactory::create()->withCodeWord($codeWord),
            new LetterSettings('', '', LetterTone::BusinessNatural, $contacts, 'qwen2.5:14b-instruct-q4_K_M'),
        );
    }
}
