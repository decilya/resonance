<?php

declare(strict_types=1);

namespace App\Module\Letter\Application;

/**
 * Получение резюме владельца с hh.ru (реализация обращается к браузерному процессу).
 */
interface HhResumesGatewayInterface
{
    /**
     * Читает список резюме под данными входа владельца.
     *
     * @param string $storageState Расшифрованные данные браузера
     * @return HhResumesFetchResult Резюме либо причина, по которой их нет
     */
    public function fetchResumes(#[\SensitiveParameter] string $storageState): HhResumesFetchResult;
}
