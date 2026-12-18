<?php

declare(strict_types=1);

namespace App\Module\Reply\Infrastructure;

use App\Module\Reply\Application\HhReplyClientInterface;
use App\Module\Reply\Application\HhReplyOutcome;
use App\Module\Reply\Application\HhReplyRequest;
use App\Module\Reply\Application\HhReplyStatus;
use App\Shared\Infrastructure\Sidecar\SidecarHttpClient;

/**
 * Клиент вспомогательного браузерного процесса (Playwright) для отправки откликов.
 *
 * Контракт: POST {sidecar}/replies/send с {storageState, vacancyUrl, letterText, hhResumeId},
 * ответ {status: sent|duplicate|limit|captcha|auth_expired|error, negotiationId?, message?}
 * (схема — docs/schemas/sidecar/send-reply.schema.json). Сбои сети и процесса не бросают
 * исключений, а возвращаются временной неудачей и учитываются предохранителем (TZ 13).
 */
final class SidecarHhReplyClient implements HhReplyClientInterface
{
    /** Имя источника в предохранителе. */
    /** Таймаут обычного запроса к процессу, секунд (TZ 13). */
    private const int REQUEST_TIMEOUT_SECONDS = 30;

    /**
     * @param SidecarHttpClient $sidecar Обращение к браузерному процессу
     */
    public function __construct(private readonly SidecarHttpClient $sidecar)
    {
    }

    /**
     * Отправляет отклик через браузерный процесс.
     *
     * @param HhReplyRequest $request Данные входа, вакансия, письмо
     * @return HhReplyOutcome Исход; сетевые сбои — TemporaryFailure
     */
    #[\Override]
    public function send(HhReplyRequest $request): HhReplyOutcome
    {
        $reply = $this->sidecar->post('/replies/send', [
            'storageState' => $request->storageState,
            'vacancyUrl' => $request->vacancyUrl,
            'letterText' => $request->letterText,
            'hhResumeId' => $request->hhResumeId,
        ], self::REQUEST_TIMEOUT_SECONDS);
        if (!$reply->reached) {
            return new HhReplyOutcome(HhReplyStatus::TemporaryFailure, null, $reply->unreachableReason);
        }

        $negotiationId = $reply->body['negotiationId'] ?? null;
        $message = $reply->body['message'] ?? '';

        return new HhReplyOutcome(
            $this->statusFrom($reply->body['status'] ?? null),
            is_string($negotiationId) ? $negotiationId : null,
            is_string($message) ? $message : '',
        );
    }

    /**
     * Переводит статус из ответа процесса во внутренний исход; неизвестное считается временной неудачей.
     *
     * @param mixed $sidecarStatus Значение поля status из ответа
     * @return HhReplyStatus Исход
     */
    private function statusFrom(mixed $sidecarStatus): HhReplyStatus
    {
        return match ($sidecarStatus) {
            'sent' => HhReplyStatus::Sent,
            'duplicate' => HhReplyStatus::Duplicate,
            'limit' => HhReplyStatus::LimitReached,
            'captcha' => HhReplyStatus::Captcha,
            'auth_expired' => HhReplyStatus::AuthExpired,
            default => HhReplyStatus::TemporaryFailure,
        };
    }
}
