<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Message\Domain;

use App\Module\Message\Domain\MessageClassifier;
use App\Module\Message\Domain\MessageType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Тесты распознавания типа входящего сообщения по правилам (TZ 8.8.3).
 */
final class MessageClassifierTest extends TestCase
{
    /**
     * Сообщения с однозначным типом: [текст, тип].
     *
     * @return iterable<string, array{string, MessageType}>
     */
    public static function confidentMessages(): iterable
    {
        yield 'приглашение на собеседование' => ['Здравствуйте! Приглашаем вас на собеседование в четверг в 15:00.', MessageType::Invitation];
        yield 'назначить встречу' => ['Давайте назначим интервью, когда вам удобно?', MessageType::Invitation];
        yield 'отказ' => ['К сожалению, мы выбрали другого кандидата.', MessageType::Rejection];
        yield 'вакансия закрыта' => ['Вакансия закрыта, спасибо за интерес.', MessageType::Rejection];
        yield 'тестовое задание' => ['Пришлите решение: тестовое задание во вложении.', MessageType::Test];
        yield 'анкета' => ['Заполните, пожалуйста, анкету по ссылке.', MessageType::Survey];
        yield 'простой вопрос' => ['Какой у вас опыт работы с PostgreSQL?', MessageType::Question];
    }

    /**
     * Сообщения без однозначного типа: неуверенность определяет, что нужна модель.
     *
     * @return iterable<string, array{string}>
     */
    public static function ambiguousMessages(): iterable
    {
        yield 'нет признаков' => ['Добрый день.'];
        yield 'отказ и приглашение вместе' => ['К сожалению, эта вакансия закрыта, но приглашаем вас на собеседование на другую.'];
        yield 'пустой текст' => [''];
    }

    /**
     * Однозначные сообщения распознаются уверенно.
     *
     * @param string $text Текст сообщения
     * @param MessageType $expectedType Ожидаемый тип
     * @return void
     */
    #[DataProvider('confidentMessages')]
    public function testConfidentClassification(string $text, MessageType $expectedType): void
    {
        $classification = (new MessageClassifier())->classify($text);

        self::assertSame($expectedType, $classification->type);
        self::assertTrue($classification->confident);
    }

    /**
     * Неоднозначные сообщения получают тип «прочее» и пометку «неуверенно».
     *
     * @param string $text Текст сообщения
     * @return void
     */
    #[DataProvider('ambiguousMessages')]
    public function testAmbiguousMessagesAreUncertainOther(string $text): void
    {
        $classification = (new MessageClassifier())->classify($text);

        self::assertSame(MessageType::Other, $classification->type);
        self::assertFalse($classification->confident);
    }

    /**
     * Регистр и пробелы не влияют на распознавание.
     *
     * @return void
     */
    public function testCaseAndSpacingAreIgnored(): void
    {
        $classification = (new MessageClassifier())->classify("К СОЖАЛЕНИЮ,\n  мы   не готовы предложить вам эту позицию.");

        self::assertSame(MessageType::Rejection, $classification->type);
    }
}
