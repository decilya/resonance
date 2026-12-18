<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Letter\UI;

use App\Module\Letter\Application\HhResume;
use App\Module\Letter\Application\HhResumesFetchResult;
use App\Module\Letter\Application\HhResumesFetchStatus;
use App\Module\Letter\Application\SyncResumesHandler;
use App\Module\Letter\UI\Http\ResumeController;
use App\Module\Letter\UI\Http\UpdateResumePayload;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Validator\Validation;
use Tests\Support\FakeHhResumesGateway;
use Tests\Support\FixedOwner;
use Tests\Support\FixedSessionStateProvider;
use Tests\Support\InMemoryResumeRepository;

/**
 * Тесты API резюме: синхронизация и список, правка, ошибки и проверка тела запроса.
 */
final class ResumeControllerTest extends TestCase
{
    /**
     * Синхронизация отвечает числом резюме, список показывает их с названием и пустым текстом; правка меняет текст и участие.
     *
     * @return void
     */
    public function testSyncListAndUpdate(): void
    {
        $resumes = new InMemoryResumeRepository();
        $controller = $this->controller(new HhResumesFetchResult(HhResumesFetchStatus::Ok, [new HhResume('abc123', 'PHP-разработчик', '')]), resumes: $resumes);

        $synced = $controller->sync();
        $resumeId = $resumes->findAll('owner-1')[0]->id;
        $listedAfterSync = $this->decode($controller->list());
        $updated = $controller->update($resumeId, new UpdateResumePayload('PHP-разработчик', 'Пять лет PHP', false));

        self::assertSame(['status' => 'synced', 'count' => 1], $this->decode($synced));
        self::assertSame(['items' => [['id' => $resumeId, 'hhResumeId' => 'abc123', 'title' => 'PHP-разработчик', 'text' => '', 'isActive' => true]]], $listedAfterSync);
        self::assertSame(['id' => $resumeId, 'title' => 'PHP-разработчик', 'text' => 'Пять лет PHP', 'isActive' => false], $this->decode($updated));
        self::assertSame(['items' => [['id' => $resumeId, 'hhResumeId' => 'abc123', 'title' => 'PHP-разработчик', 'text' => 'Пять лет PHP', 'isActive' => false]]], $this->decode($controller->list()));
    }

    /**
     * Правка несуществующего резюме — 404.
     *
     * @return void
     */
    public function testUpdateOfUnknownResumeIsNotFound(): void
    {
        $response = $this->controller(new HhResumesFetchResult(HhResumesFetchStatus::Ok))->update('018f0000-0000-7000-8000-00000000dead', new UpdateResumePayload('x', '', true));

        self::assertSame(404, $response->getStatusCode());
    }

    /**
     * Исходы синхронизации: вход устарел и капча — 409, недоступность — 503, нет подключения — 409.
     *
     * @return void
     */
    public function testSyncErrorsAreMapped(): void
    {
        self::assertSame('auth_expired', $this->errorCode($this->controller(new HhResumesFetchResult(HhResumesFetchStatus::AuthExpired))->sync()));
        self::assertSame('captcha_required', $this->errorCode($this->controller(new HhResumesFetchResult(HhResumesFetchStatus::Captcha))->sync()));
        self::assertSame(503, $this->controller(new HhResumesFetchResult(HhResumesFetchStatus::Unavailable))->sync()->getStatusCode());
        $notConnected = $this->controller(new HhResumesFetchResult(HhResumesFetchStatus::Ok), connected: false)->sync();
        self::assertSame(409, $notConnected->getStatusCode());
        self::assertSame('hh_not_connected', $this->errorCode($notConnected));
    }

    /**
     * Название обязательно, текст ограничен.
     *
     * @return void
     */
    public function testPayloadValidation(): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        self::assertCount(0, $validator->validate(new UpdateResumePayload('PHP', '', true)));
        self::assertGreaterThan(0, count($validator->validate(new UpdateResumePayload('', 'текст', true))));
        self::assertGreaterThan(0, count($validator->validate(new UpdateResumePayload('PHP', str_repeat('я', 20001), true))));
    }

    /**
     * Собирает контроллер над хранилищем в памяти и заготовкой hh.ru.
     *
     * @param HhResumesFetchResult $fetchResult Что отдаст hh.ru
     * @param bool $connected Подключён ли владелец
     * @param InMemoryResumeRepository $resumes Хранилище резюме
     * @return ResumeController Контроллер
     */
    private function controller(HhResumesFetchResult $fetchResult, bool $connected = true, InMemoryResumeRepository $resumes = new InMemoryResumeRepository()): ResumeController
    {
        return new ResumeController(
            new FixedOwner(),
            $resumes,
            new SyncResumesHandler(new FixedSessionStateProvider($connected ? '{"cookies":[]}' : null), new FakeHhResumesGateway($fetchResult), $resumes),
        );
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
     * Код ошибки из ответа единой формы.
     *
     * @param JsonResponse $response Ответ с ошибкой
     * @return string Код ошибки
     */
    private function errorCode(JsonResponse $response): string
    {
        $error = $this->decode($response)['error'] ?? null;
        self::assertIsArray($error);
        self::assertIsString($error['code'] ?? null);

        return $error['code'];
    }
}
