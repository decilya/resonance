<?php

declare(strict_types=1);

namespace App\Module\Message\Infrastructure;

use App\Shared\Domain\OperatorNotifierInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Уведомления владельцу в Telegram через Bot API (sendMessage).
 *
 * Уведомление — «по возможности»: ошибка Telegram не должна ронять обработку
 * (сообщение уже сохранено), поэтому сбой пишется в журнал, а не пробрасывается.
 * Без токена или чата уведомитель выключен и только пишет в журнал.
 * Токен бота в журнал не попадает: ни в адрес запроса, ни в текст ошибки.
 */
final class TelegramNotifier implements OperatorNotifierInterface
{
    /** Таймаут запроса к Telegram, секунд. */
    private const REQUEST_TIMEOUT_SECONDS = 10;

    /**
     * @param HttpClientInterface $httpClient HTTP-клиент
     * @param LoggerInterface $logger Журнал
     * @param string $botToken Токен бота; пустой — уведомления выключены
     * @param string $chatId Номер чата владельца; пустой — уведомления выключены
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        private readonly string $botToken,
        private readonly string $chatId,
    ) {
    }

    /**
     * Отправляет сообщение владельцу.
     *
     * @param string $message Текст уведомления
     * @return void
     */
    #[\Override]
    public function notify(string $message): void
    {
        if ($this->botToken === '' || $this->chatId === '') {
            $this->logger->notice('Telegram не настроен, уведомление не отправлено: ' . $message);

            return;
        }

        try {
            $response = $this->httpClient->request('POST', 'https://api.telegram.org/bot' . $this->botToken . '/sendMessage', [
                'json' => ['chat_id' => $this->chatId, 'text' => $message, 'disable_web_page_preview' => true],
                'timeout' => self::REQUEST_TIMEOUT_SECONDS,
            ]);
            if ($response->getStatusCode() >= 400) {
                $this->logger->error('Telegram не принял уведомление', ['statusCode' => $response->getStatusCode()]);
            }
        } catch (TransportException) {
            // Сообщение исключения содержит адрес с токеном — в журнал не пишем.
            $this->logger->error('Telegram недоступен, уведомление не отправлено');
        }
    }
}
