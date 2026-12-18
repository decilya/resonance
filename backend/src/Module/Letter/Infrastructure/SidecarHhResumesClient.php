<?php

declare(strict_types=1);

namespace App\Module\Letter\Infrastructure;

use App\Module\Letter\Application\HhResume;
use App\Module\Letter\Application\HhResumesFetchResult;
use App\Module\Letter\Application\HhResumesFetchStatus;
use App\Module\Letter\Application\HhResumesGatewayInterface;
use App\Shared\Infrastructure\Sidecar\SidecarHttpClient;

/**
 * Получение резюме через браузерный процесс (TZ 13), метод POST /resumes/list (схема docs/schemas/sidecar/resumes.schema.json).
 */
final class SidecarHhResumesClient implements HhResumesGatewayInterface
{
    /** Таймаут обычного запроса, секунд (TZ 13). */
    private const int REQUEST_TIMEOUT_SECONDS = 30;

    /**
     * @param SidecarHttpClient $sidecar Обращение к браузерному процессу
     */
    public function __construct(private readonly SidecarHttpClient $sidecar)
    {
    }

    /**
     * Читает список резюме.
     *
     * @param string $storageState Расшифрованные данные браузера
     * @return HhResumesFetchResult Резюме либо причина, по которой их нет
     */
    #[\Override]
    public function fetchResumes(#[\SensitiveParameter] string $storageState): HhResumesFetchResult
    {
        $reply = $this->sidecar->post('/resumes/list', ['storageState' => $storageState], self::REQUEST_TIMEOUT_SECONDS);
        if (!$reply->reached) {
            return new HhResumesFetchResult(HhResumesFetchStatus::Unavailable);
        }

        return match ($reply->body['status'] ?? null) {
            'ok' => new HhResumesFetchResult(HhResumesFetchStatus::Ok, $this->parseResumes($reply->body['resumes'] ?? [])),
            'auth_expired' => new HhResumesFetchResult(HhResumesFetchStatus::AuthExpired),
            'captcha' => new HhResumesFetchResult(HhResumesFetchStatus::Captcha),
            default => new HhResumesFetchResult(HhResumesFetchStatus::Unavailable),
        };
    }

    /**
     * Разбирает список резюме из ответа; записи неверной формы пропускаются.
     *
     * @param mixed $answerResumes Поле resumes ответа процесса
     * @return list<HhResume> Резюме
     */
    private function parseResumes(mixed $answerResumes): array
    {
        $resumes = [];
        foreach (is_array($answerResumes) ? $answerResumes : [] as $answerResume) {
            $hhResumeId = is_array($answerResume) ? ($answerResume['hhResumeId'] ?? null) : null;
            $title = is_array($answerResume) ? ($answerResume['title'] ?? null) : null;
            $text = is_array($answerResume) ? ($answerResume['text'] ?? null) : null;
            if (is_string($hhResumeId) && is_string($title) && is_string($text)) {
                $resumes[] = new HhResume($hhResumeId, $title, $text);
            }
        }

        return $resumes;
    }
}
