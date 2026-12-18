<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Letter\Domain;

use App\Module\Letter\Domain\LetterValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Тесты проверки готового письма (TZ 8.6.4, раздел 14 «Проверка готового письма»).
 */
final class LetterValidatorTest extends TestCase
{
    private const string GOOD_LETTER = 'Пять лет пишу на PHP и Symfony. Делал высоконагруженные API с PostgreSQL и Kafka. Ваш стек совпадает с моим опытом.';

    /**
     * Хорошее письмо проходит без замечаний.
     *
     * @return void
     */
    public function testGoodLetterHasNoViolations(): void
    {
        $validation = (new LetterValidator())->validate(self::GOOD_LETTER, null);

        self::assertTrue($validation->isValid());
        self::assertSame([], $validation->violations);
    }

    /**
     * Запрещённые вежливые обороты: [письмо с оборотом].
     *
     * @return iterable<string, array{string}>
     */
    public static function lettersWithForbiddenPhrases(): iterable
    {
        yield 'спасибо за внимание' => [self::GOOD_LETTER . ' Спасибо за внимание.'];
        yield 'с уважением' => [self::GOOD_LETTER . ' С уважением, кандидат.'];
        yield 'буду рад обсудить (женский род)' => [self::GOOD_LETTER . ' Буду рада обсудить детали.'];
        yield 'готов ответить на вопросы' => [self::GOOD_LETTER . ' Готов ответить на любые вопросы.'];
        yield 'если возникнут вопросы' => [self::GOOD_LETTER . ' Если возникнут вопросы, обращайтесь.'];
        yield 'жду вашего ответа с лишними пробелами и регистром' => [self::GOOD_LETTER . "  ЖДУ   ВАШЕГО\nОТВЕТА."];
        yield 'заранее благодарю' => [self::GOOD_LETTER . ' Заранее благодарю.'];
        yield 'вступление про интерес' => ['Меня заинтересовала ваша вакансия. Пять лет пишу на PHP. Знаю Symfony и Kafka.'];
    }

    /**
     * Запрещённые обороты находятся независимо от регистра, пробелов и рода.
     *
     * @param string $letter Письмо с запрещённым оборотом
     * @return void
     */
    #[DataProvider('lettersWithForbiddenPhrases')]
    public function testForbiddenPhraseIsReported(string $letter): void
    {
        $validation = (new LetterValidator())->validate($letter, null);

        self::assertFalse($validation->isValid());
        self::assertStringContainsString('Запрещённый оборот', $validation->violations[0]);
    }

    /**
     * Длинное и среднее тире заменяются дефисом и замечанием не считаются.
     *
     * @return void
     */
    public function testDashesAreReplacedNotReported(): void
    {
        $validation = (new LetterValidator())->validate('Пять лет в PHP — это Symfony. Делал API – быстро. Знаю Kafka.', null);

        self::assertTrue($validation->isValid());
        self::assertSame('Пять лет в PHP - это Symfony. Делал API - быстро. Знаю Kafka.', $validation->text);
    }

    /**
     * Число предложений вне диапазона 3–6 — замечание.
     *
     * @return void
     */
    public function testSentenceCountOutsideRangeIsReported(): void
    {
        $validator = new LetterValidator();

        self::assertFalse($validator->validate('Пишу на PHP. Знаю Symfony.', null)->isValid());
        self::assertFalse($validator->validate('Раз. Два. Три. Четыре. Пять. Шесть. Семь.', null)->isValid());
        self::assertTrue($validator->validate('Раз. Два. Три. Четыре. Пять. Шесть.', null)->isValid());
    }

    /**
     * Сокращения и десятичные числа не делят предложение: «т.д. Делал API» — одно предложение с продолжением.
     *
     * @return void
     */
    public function testAbbreviationsAndDecimalsDoNotSplitSentences(): void
    {
        $validator = new LetterValidator();

        // Три настоящих предложения, но восемь точек после сокращений: без защиты письмо получило бы ложный отказ (больше 6).
        self::assertTrue($validator->validate('Знаю PHP, Go, SQL и т.д. и т.п. Работал с 5 млн. пользователей, 20 тыс. заказов и т.д. Сэкономил 3.5 млн. руб. в год.', null)->isValid());
    }

    /**
     * Знаки разметки (решётка, звёздочка, обратная кавычка, квадратные скобки) запрещены.
     *
     * @return void
     */
    public function testMarkupIsReported(): void
    {
        $validation = (new LetterValidator())->validate('**Пять лет** в PHP. Знаю Symfony. Делал API [проект].', null);

        self::assertFalse($validation->isValid());
        self::assertStringContainsString('разметки', implode(' ', $validation->violations));
    }

    /**
     * Кодовое слово обязано присутствовать в точности; без требуемого слова проверка его не ищет.
     *
     * @return void
     */
    public function testCodeWordMustBePresentExactly(): void
    {
        $validator = new LetterValidator();

        self::assertTrue($validator->validate(self::GOOD_LETTER . ' Радуга.', 'Радуга')->isValid());
        self::assertFalse($validator->validate(self::GOOD_LETTER, 'Радуга')->isValid());
        self::assertFalse($validator->validate(self::GOOD_LETTER . ' радуга.', 'Радуга')->isValid());
        self::assertTrue($validator->validate(self::GOOD_LETTER, null)->isValid());
    }

    /**
     * Фразы о недостающем опыте запрещены: письмо пишет только о совпадениях.
     *
     * @return void
     */
    public function testMissingExperiencePhrasesAreReported(): void
    {
        $validator = new LetterValidator();

        self::assertFalse($validator->validate('Пять лет в PHP. Знаю Symfony. С Go нет опыта.', null)->isValid());
        self::assertFalse($validator->validate('Пять лет в PHP. Знаю Symfony. С Kafka не работал.', null)->isValid());
        self::assertFalse($validator->validate('Пять лет в PHP. Знаю Symfony. Про Redis в резюме не указано.', null)->isValid());
    }
}
