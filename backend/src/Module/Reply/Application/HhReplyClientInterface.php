<?php

declare(strict_types=1);

namespace App\Module\Reply\Application;

/**
 * Отправка отклика на hh.ru (через вспомогательный браузерный процесс).
 */
interface HhReplyClientInterface
{
    /**
     * Отправляет отклик. Сбои сети и процесса возвращаются исходом TemporaryFailure, а не исключением.
     *
     * @param HhReplyRequest $request Данные входа, вакансия и письмо
     * @return HhReplyOutcome Исход попытки
     */
    public function send(HhReplyRequest $request): HhReplyOutcome;
}
