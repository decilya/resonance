<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Module\Letter\Application\HhResumesFetchResult;
use App\Module\Letter\Application\HhResumesGatewayInterface;

/**
 * Получение резюме с hh.ru для тестов: заданный итог; запоминает, под какими данными входа спрашивали.
 */
final class FakeHhResumesGateway implements HhResumesGatewayInterface
{
    /** @var list<string> Данные входа, с которыми обращались */
    public array $requestedStates = [];

    /**
     * @param HhResumesFetchResult $result Итог, который вернётся
     */
    public function __construct(private readonly HhResumesFetchResult $result)
    {
    }

    /**
     * Возвращает заданный итог.
     *
     * @param string $storageState Данные входа
     * @return HhResumesFetchResult Итог
     */
    #[\Override]
    public function fetchResumes(string $storageState): HhResumesFetchResult
    {
        $this->requestedStates[] = $storageState;

        return $this->result;
    }
}
