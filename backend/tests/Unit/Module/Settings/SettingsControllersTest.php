<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Settings;

use App\Module\Filter\Application\GetFilterSettingsQueryHandler;
use App\Module\Filter\Application\UpdateFilterSettingsHandler;
use App\Module\Filter\UI\Http\SettingsController;
use App\Module\Filter\UI\Http\UpdateSettingsPayload;
use App\Module\Letter\Application\GetLetterSettingsQueryHandler;
use App\Module\Letter\Application\UpdateLetterSettingsHandler;
use App\Module\Letter\Domain\LetterPrompt;
use App\Module\Letter\Domain\LetterTone;
use App\Module\Letter\UI\Http\LetterSettingsController;
use App\Module\Letter\UI\Http\UpdateLetterSettingsPayload;
use App\Module\Reply\Application\GetPacingSettingsQueryHandler;
use App\Module\Reply\Application\UpdatePacingSettingsHandler;
use App\Module\Reply\UI\Http\PacingSettingsController;
use App\Module\Reply\UI\Http\PacingSettingsPayload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Validator\Validation;
use Tests\Support\FixedOwner;
use Tests\Support\InMemoryFilterSettingsRepository;
use Tests\Support\InMemoryLetterSettingsRepository;
use Tests\Support\InMemoryPacingSettingsRepository;

/**
 * Тесты контроллеров настроек: отбор, письма, распределение откликов (TZ 6.4, 10).
 */
final class SettingsControllersTest extends TestCase
{
    /**
     * Настройки отбора: до сохранения — «без ограничений»; после сохранения списки очищены от пробелов,
     * пустых записей и повторов без учёта регистра.
     *
     * @return void
     */
    public function testFilterSettingsAreCleanedOnSave(): void
    {
        $repository = new InMemoryFilterSettingsRepository();
        $controller = new SettingsController(new FixedOwner(), new GetFilterSettingsQueryHandler($repository), new UpdateFilterSettingsHandler($repository));

        $initial = $this->decode($controller->get());
        self::assertNull($initial['minSalary']);
        self::assertSame([], $initial['stopWords']);

        $saved = $this->decode($controller->update(new UpdateSettingsPayload(
            90000,
            false,
            [' Москва ', 'москва', '', 'Казань'],
            ['remote'],
            ['full'],
            ['стартап', 'СТАРТАП', '  '],
            ['ООО Ромашка'],
            true,
            'Ищу Symfony',
        )));

        self::assertSame(90000, $saved['minSalary']);
        self::assertFalse($saved['allowUnspecifiedSalary']);
        self::assertSame(['Москва', 'Казань'], $saved['cities']);
        self::assertSame(['стартап'], $saved['stopWords']);
        self::assertSame($saved, $this->decode($controller->get()));
    }

    /**
     * Настройки писем: заводской текст отдаётся рядом; текст, совпадающий с заводским, хранится пустым.
     *
     * @return void
     */
    public function testLetterSettingsKeepFactoryPromptEmpty(): void
    {
        $repository = new InMemoryLetterSettingsRepository();
        $controller = new LetterSettingsController(new FixedOwner(), new GetLetterSettingsQueryHandler($repository), new UpdateLetterSettingsHandler($repository));

        $initial = $this->decode($controller->get());
        self::assertSame('', $initial['systemPrompt']);
        self::assertSame(LetterPrompt::DEFAULT, $initial['defaultSystemPrompt']);

        $withFactoryText = $this->decode($controller->update(new UpdateLetterSettingsPayload(LetterPrompt::DEFAULT, '  Упомяни Kafka  ', LetterTone::Friendly, '  Telegram: @me ', 'qwen2.5:14b-instruct-q4_K_M')));
        self::assertSame('', $withFactoryText['systemPrompt']);
        self::assertSame('Упомяни Kafka', $withFactoryText['aiInstructions']);
        self::assertSame('friendly', $withFactoryText['tone']);
        self::assertSame('Telegram: @me', $withFactoryText['contacts']);

        $withOwnText = $this->decode($controller->update(new UpdateLetterSettingsPayload('Пиши очень коротко.', '', LetterTone::Formal, '', 'qwen2.5:7b')));
        self::assertSame('Пиши очень коротко.', $withOwnText['systemPrompt']);
        self::assertSame('qwen2.5:7b', $withOwnText['llmModel']);
    }

    /**
     * Настройки распределения читаются и сохраняются как есть.
     *
     * @return void
     */
    public function testPacingSettingsRoundTrip(): void
    {
        $repository = new InMemoryPacingSettingsRepository();
        $controller = new PacingSettingsController(new FixedOwner(), new GetPacingSettingsQueryHandler($repository), new UpdatePacingSettingsHandler($repository));

        self::assertSame(['minGapSeconds' => 30, 'maxGapSeconds' => 180, 'nightPauseEnabled' => true], $this->decode($controller->get()));

        $saved = $this->decode($controller->update(new PacingSettingsPayload(45, 300, false)));
        self::assertSame(['minGapSeconds' => 45, 'maxGapSeconds' => 300, 'nightPauseEnabled' => false], $saved);
        self::assertSame($saved, $this->decode($controller->get()));
    }

    /**
     * Объекты запросов и их допустимость: [объект, ожидается ли отсутствие нарушений].
     *
     * @return iterable<string, array{object, bool}>
     */
    public static function payloadsWithExpectedValidity(): iterable
    {
        yield 'настройки отбора по умолчанию' => [self::filterPayload(), true];
        yield 'отрицательная зарплата' => [self::filterPayload(minSalary: -1), false];
        yield 'формат работы не из списка' => [self::filterPayload(workFormats: ['на луне']), false];
        yield 'занятость не из списка' => [self::filterPayload(employmentTypes: ['full', 'forever']), false];
        yield 'ровно 50 стоп-слов' => [self::filterPayload(stopWords: array_fill(0, 50, 'слово')), true];
        yield '51 стоп-слово' => [self::filterPayload(stopWords: array_fill(0, 51, 'слово')), false];
        yield 'задание для модели 8000 знаков' => [self::filterPayload(aiFilterPrompt: str_repeat('я', 8000)), true];
        yield 'задание для модели 8001 знак' => [self::filterPayload(aiFilterPrompt: str_repeat('я', 8001)), false];
        yield 'письма: допустимые границы' => [new UpdateLetterSettingsPayload(str_repeat('я', 8000), str_repeat('я', 2000), LetterTone::Formal, str_repeat('я', 300), 'm'), true];
        yield 'письма: указания 2001' => [new UpdateLetterSettingsPayload('', str_repeat('я', 2001), LetterTone::Formal, '', 'm'), false];
        yield 'письма: контакты 301' => [new UpdateLetterSettingsPayload('', '', LetterTone::Formal, str_repeat('я', 301), 'm'), false];
        yield 'письма: модель пустая' => [new UpdateLetterSettingsPayload('', '', LetterTone::Formal, '', ''), false];
        yield 'письма: задание 8001' => [new UpdateLetterSettingsPayload(str_repeat('я', 8001), '', LetterTone::Formal, '', 'm'), false];
        yield 'промежутки 10–600' => [new PacingSettingsPayload(10, 600, true), true];
        yield 'минимум меньше 10' => [new PacingSettingsPayload(9, 100, true), false];
        yield 'максимум больше 600' => [new PacingSettingsPayload(30, 601, true), false];
        yield 'минимум больше максимума' => [new PacingSettingsPayload(200, 100, true), false];
    }

    /**
     * Ограничения описаны атрибутами объектов запросов (TZ 6.4), а не вручную в контроллере.
     *
     * @param object $payload Объект запроса
     * @param bool $expectedValid Ожидается ли отсутствие нарушений
     * @return void
     */
    #[DataProvider('payloadsWithExpectedValidity')]
    public function testPayloadValidationRules(object $payload, bool $expectedValid): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        self::assertSame($expectedValid, count($validator->validate($payload)) === 0);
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

    /**
     * Строит объект запроса настроек отбора; незаданные поля — допустимые значения по умолчанию.
     *
     * @param int|null $minSalary Наименьшая зарплата
     * @param list<string> $cities Города
     * @param list<string> $workFormats Форматы работы
     * @param list<string> $employmentTypes Виды занятости
     * @param list<string> $stopWords Стоп-слова
     * @param string $aiFilterPrompt Текст правил для модели
     * @return UpdateSettingsPayload Объект запроса
     */
    private static function filterPayload(
        ?int $minSalary = null,
        array $cities = [],
        array $workFormats = [],
        array $employmentTypes = [],
        array $stopWords = [],
        string $aiFilterPrompt = '',
    ): UpdateSettingsPayload {
        return new UpdateSettingsPayload($minSalary, true, $cities, $workFormats, $employmentTypes, $stopWords, [], true, $aiFilterPrompt);
    }
}
