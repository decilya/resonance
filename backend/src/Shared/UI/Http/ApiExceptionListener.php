<?php

declare(strict_types=1);

namespace App\Shared\UI\Http;

use OutOfBoundsException;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Превращает исключения в единую форму ошибок API (TZ 10): нарушения проверки — 422 с перечнем полей,
 * отсутствующая сущность — 404, неожиданное — 500 без подробностей наружу (они пишутся в журнал).
 */
#[AsEventListener(event: 'kernel.exception', method: 'onException')]
final class ApiExceptionListener
{
    /**
     * @param LoggerInterface $logger Журнал для неожиданных исключений
     */
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    /**
     * Строит ответ на исключение запроса к API.
     *
     * @param ExceptionEvent $event Событие исключения
     * @return void
     */
    public function onException(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), ApiAuthenticationListener::API_PREFIX)) {
            return;
        }

        $failure = $event->getThrowable();
        $validationFailure = $failure instanceof ValidationFailedException ? $failure : $failure->getPrevious();

        if ($validationFailure instanceof ValidationFailedException) {
            $event->setResponse(ApiErrorResponse::create(422, 'validation_failed', 'Данные запроса не прошли проверку', [
                'violations' => $this->describeViolations($validationFailure),
            ]));

            return;
        }
        if ($failure instanceof OutOfBoundsException) {
            $event->setResponse(ApiErrorResponse::create(404, 'not_found', 'Не найдено'));

            return;
        }
        if ($failure instanceof HttpExceptionInterface) {
            $event->setResponse(ApiErrorResponse::create($failure->getStatusCode(), $this->codeForStatus($failure->getStatusCode()), $this->messageForStatus($failure->getStatusCode())));

            return;
        }

        $this->logger->error('Необработанное исключение API', ['exception' => $failure]);
        $event->setResponse(ApiErrorResponse::create(500, 'internal_error', 'Внутренняя ошибка сервера'));
    }

    /**
     * Описывает нарушения проверки для ответа.
     *
     * @param ValidationFailedException $failure Исключение с нарушениями
     * @return list<array{field: string, message: string}> Поле и сообщение для каждого нарушения
     */
    private function describeViolations(ValidationFailedException $failure): array
    {
        $violations = [];
        /** @var ConstraintViolationInterface $violation */
        foreach ($failure->getViolations() as $violation) {
            $violations[] = ['field' => $violation->getPropertyPath(), 'message' => (string) $violation->getMessage()];
        }

        return $violations;
    }

    /**
     * Машинный код ошибки по HTTP-коду.
     *
     * @param int $statusCode HTTP-код
     * @return string Код ошибки
     */
    private function codeForStatus(int $statusCode): string
    {
        return match ($statusCode) {
            400 => 'bad_request',
            401 => 'unauthorized',
            403 => 'forbidden',
            404 => 'not_found',
            405 => 'method_not_allowed',
            409 => 'conflict',
            429 => 'rate_limited',
            default => 'http_error',
        };
    }

    /**
     * Сообщение по HTTP-коду; тексты исключений фреймворка наружу не отдаются.
     *
     * @param int $statusCode HTTP-код
     * @return string Сообщение для человека
     */
    private function messageForStatus(int $statusCode): string
    {
        return match ($statusCode) {
            400 => 'Неверный запрос',
            401 => 'Нужен действительный токен доступа',
            403 => 'Доступ запрещён',
            404 => 'Не найдено',
            405 => 'Метод не поддерживается',
            409 => 'Конфликт состояния',
            429 => 'Слишком много запросов, попробуйте позже',
            default => 'Ошибка запроса',
        };
    }
}
