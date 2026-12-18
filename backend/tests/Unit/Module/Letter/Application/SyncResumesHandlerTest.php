<?php

declare(strict_types=1);

namespace Tests\Unit\Module\Letter\Application;

use App\Module\Letter\Application\HhResume;
use App\Module\Letter\Application\HhResumesFetchResult;
use App\Module\Letter\Application\HhResumesFetchStatus;
use App\Module\Letter\Application\SyncResumesHandler;
use App\Module\Letter\Application\SyncResumesStatus;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeHhResumesGateway;
use Tests\Support\FixedSessionStateProvider;
use Tests\Support\InMemoryResumeRepository;

/**
 * Тесты синхронизации резюме: данные входа берутся у владельца, исходы hh.ru переводятся в статусы,
 * повторная синхронизация не плодит дубли и не затирает вписанный текст.
 */
final class SyncResumesHandlerTest extends TestCase
{
    private const string OWNER = 'owner-1';

    /**
     * Резюме сохраняются, а на втором проходе обновляется название, но вписанный владельцем текст остаётся.
     *
     * @return void
     */
    public function testSyncSavesThenKeepsEditedTextOnRepeat(): void
    {
        $resumes = new InMemoryResumeRepository();
        $gateway = new FakeHhResumesGateway(new HhResumesFetchResult(HhResumesFetchStatus::Ok, [new HhResume('abc123', 'PHP-разработчик', '')]));
        $handler = new SyncResumesHandler(new FixedSessionStateProvider('{"cookies":[]}'), $gateway, $resumes);

        $first = $handler->syncResumes(self::OWNER);
        $resumeId = $resumes->findAll(self::OWNER)[0]->id;
        $resumes->update(self::OWNER, $resumeId, 'PHP-разработчик', 'Пять лет PHP', true);
        $second = (new SyncResumesHandler(
            new FixedSessionStateProvider('{"cookies":[]}'),
            new FakeHhResumesGateway(new HhResumesFetchResult(HhResumesFetchStatus::Ok, [new HhResume('abc123', 'Senior PHP', '')])),
            $resumes,
        ))->syncResumes(self::OWNER);

        self::assertSame(SyncResumesStatus::Synced, $first->status);
        self::assertSame(1, $first->syncedCount);
        self::assertSame(SyncResumesStatus::Synced, $second->status);
        $saved = $resumes->findAll(self::OWNER);
        self::assertCount(1, $saved);
        self::assertSame('Senior PHP', $saved[0]->title);
        self::assertSame('Пять лет PHP', $saved[0]->text);
        self::assertSame(['{"cookies":[]}'], $gateway->requestedStates);
    }

    /**
     * Нет подключения: hh.ru не вызывается, статус «не подключено».
     *
     * @return void
     */
    public function testNotConnectedDoesNotCallHh(): void
    {
        $gateway = new FakeHhResumesGateway(new HhResumesFetchResult(HhResumesFetchStatus::Ok));

        $result = (new SyncResumesHandler(new FixedSessionStateProvider(null), $gateway, new InMemoryResumeRepository()))->syncResumes(self::OWNER);

        self::assertSame(SyncResumesStatus::NotConnected, $result->status);
        self::assertSame([], $gateway->requestedStates);
    }

    /**
     * Вход устарел, капча и недоступность: свои статусы, в хранилище ничего не пишется.
     *
     * @return void
     */
    public function testRefusalsAreMappedAndNothingIsSaved(): void
    {
        $expected = [
            [HhResumesFetchStatus::AuthExpired, SyncResumesStatus::AuthExpired],
            [HhResumesFetchStatus::Captcha, SyncResumesStatus::Captcha],
            [HhResumesFetchStatus::Unavailable, SyncResumesStatus::Unavailable],
        ];
        $resumes = new InMemoryResumeRepository();

        foreach ($expected as [$fetchStatus, $syncStatus]) {
            $result = (new SyncResumesHandler(new FixedSessionStateProvider('{}'), new FakeHhResumesGateway(new HhResumesFetchResult($fetchStatus)), $resumes))->syncResumes(self::OWNER);

            self::assertSame($syncStatus, $result->status);
        }
        self::assertSame([], $resumes->findAll(self::OWNER));
    }
}
