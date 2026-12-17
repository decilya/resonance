<?php

declare(strict_types=1);

namespace App\Module\Vacancy\UI\Messaging;

use App\Module\Vacancy\Application\HhAccessDeniedException;
use App\Module\Vacancy\Application\HhApiUnavailableException;
use App\Module\Vacancy\Application\HhRateLimitedException;
use App\Module\Vacancy\Application\ParseSearchCommand;
use App\Module\Vacancy\Application\ParseSearchHandler;
use App\Shared\Application\Messaging\ConsumeOutcome;
use App\Shared\Application\Messaging\InboundMessage;
use App\Shared\Application\Messaging\MalformedMessageException;
use App\Shared\Application\Messaging\MessageHandlerInterface;

/**
 * Адаптер сообщения vacancy.search.request: разбирает задание на поиск и запускает обход выдачи hh.ru.
 * Тонкий слой, как контроллер: решает только, что делать с сообщением после результата или неудачи.
 */
final class ParseSearchMessageHandler implements MessageHandlerInterface
{
    /**
     * @param ParseSearchHandler $parseSearch Обработчик поиска вакансий
     */
    public function __construct(private readonly ParseSearchHandler $parseSearch)
    {
    }

    /**
     * Топик заданий на поиск.
     *
     * @return string Имя топика
     */
    #[\Override]
    public function topic(): string
    {
        return 'vacancy.search.request';
    }

    /**
     * Выполняет задание на поиск: 429 откладывает сообщение, недоступность hh.ru — повтор, отказ в доступе — постоянная неудача.
     *
     * @param InboundMessage $message Сообщение с номером и текстом поисковой фразы
     * @return ConsumeOutcome Что делать с сообщением
     * @throws MalformedMessageException Если в сообщении нет номера фразы или её текста
     */
    #[\Override]
    public function handle(InboundMessage $message): ConsumeOutcome
    {
        $command = new ParseSearchCommand($message->requireString('searchQueryId'), $message->requireString('queryText'));

        try {
            $this->parseSearch->parseSearch($command);
        } catch (HhRateLimitedException $rateLimit) {
            return ConsumeOutcome::postpone($rateLimit->getMessage(), $rateLimit->retryAfterSeconds);
        } catch (HhApiUnavailableException $unavailable) {
            return ConsumeOutcome::retry($unavailable->getMessage());
        } catch (HhAccessDeniedException $accessDenied) {
            return ConsumeOutcome::deadLetter($accessDenied->getMessage());
        }

        return ConsumeOutcome::done();
    }
}
