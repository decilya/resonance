<?php

declare(strict_types=1);

namespace Tests\Integration\Module\Sidecar;

use App\Module\Auth\Application\AuthStartStatus;
use App\Module\Auth\Application\AuthVerifyStatus;
use App\Module\Auth\Application\PasswordLoginStatus;
use App\Module\Auth\Application\SessionCheckOutcome;
use App\Module\Auth\Domain\ContactType;
use App\Module\Auth\Infrastructure\SidecarHhAuthClient;
use App\Module\Letter\Application\HhResumesFetchStatus;
use App\Module\Letter\Infrastructure\SidecarHhResumesClient;
use App\Module\Message\Application\NegotiationFetchStatus;
use App\Module\Message\Domain\MessageSender;
use App\Module\Message\Infrastructure\SidecarNegotiationsClient;
use App\Module\Reply\Application\HhReplyOutcome;
use App\Module\Reply\Application\HhReplyRequest;
use App\Module\Reply\Application\HhReplyStatus;
use App\Module\Reply\Infrastructure\SidecarHhReplyClient;
use App\Shared\Infrastructure\Sidecar\SidecarHttpClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\HttpClient;
use Tests\Support\InMemoryCircuitBreaker;

/**
 * Контрактные тесты (TZ 13): настоящие PHP-клиенты вспомогательного браузерного процесса против процесса с драйвером-заглушкой
 * (SIDECAR_DRIVER=stub, сервис playwright-stub профиля e2e): формы запросов и ответов сходятся с обеих сторон.
 * Браузер и hh.ru не участвуют: проверяется договорённость об обмене, а не сценарии на сайте.
 * Без запущенного playwright-stub тесты пропускаются: запуск — `docker compose --profile e2e up -d playwright-stub`.
 */
final class SidecarContractTest extends TestCase
{
    private const string STORAGE_STATE = '{"cookies":[]}';

    private string $sidecarUrl;

    /**
     * Находит процесс-заглушку или пропускает тест.
     *
     * @return void
     */
    #[\Override]
    protected function setUp(): void
    {
        $configuredUrl = $_SERVER['PLAYWRIGHT_STUB_URL'] ?? null;
        $this->sidecarUrl = is_string($configuredUrl) ? $configuredUrl : 'http://playwright-stub:3001';
        try {
            HttpClient::create()->request('GET', $this->sidecarUrl . '/health', ['timeout' => 2])->getStatusCode();
        } catch (\Throwable) {
            self::markTestSkipped('playwright-stub не запущен: docker compose --profile e2e up -d playwright-stub');
        }
    }

    /**
     * Вход: код отправлен, капча, недоступность; подтверждение кода: подключено с данными браузера и сроком, неверный код, капча.
     *
     * @return void
     */
    public function testAuthClientAgainstStubProcess(): void
    {
        $client = new SidecarHhAuthClient(new SidecarHttpClient(HttpClient::create(), new InMemoryCircuitBreaker(), $this->sidecarUrl));

        $started = $client->requestCode(ContactType::Phone, '+79990000000');
        self::assertSame(AuthStartStatus::CodeSent, $started->status);
        self::assertNotSame('', $started->loginState);
        self::assertSame(AuthStartStatus::Captcha, $client->requestCode(ContactType::Phone, '+79990000001')->status);
        self::assertSame(AuthStartStatus::Unavailable, $client->requestCode(ContactType::Email, 'x@y.z0002')->status);

        $connected = $client->submitCode(ContactType::Phone, '+79990000000', $started->loginState, '000000');
        self::assertSame(AuthVerifyStatus::Connected, $connected->status);
        self::assertStringContainsString('hhtoken', $connected->storageState);
        self::assertNotNull($connected->expiresAt);
        self::assertSame(AuthVerifyStatus::InvalidCode, $client->submitCode(ContactType::Phone, '+79990000000', $started->loginState, '111111')->status);
        self::assertSame(AuthVerifyStatus::Captcha, $client->submitCode(ContactType::Phone, '+79990000000', $started->loginState, '222222')->status);

        self::assertSame(SessionCheckOutcome::Valid, $client->checkSession(self::STORAGE_STATE));
        self::assertSame(SessionCheckOutcome::Expired, $client->checkSession('{"expired":true}'));
        self::assertSame(SessionCheckOutcome::Unavailable, $client->checkSession('{"broken":true}'));
    }

    /**
     * Вход по паролю: подключено с данными браузера и сроком, дополнительный код с состоянием входа, отказ, капча, недоступность.
     *
     * @return void
     */
    public function testPasswordLoginAgainstStubProcess(): void
    {
        $client = new SidecarHhAuthClient(new SidecarHttpClient(HttpClient::create(), new InMemoryCircuitBreaker(), $this->sidecarUrl));

        $connected = $client->loginWithPassword(ContactType::Phone, '+79990000000', 'correct-password');
        self::assertSame(PasswordLoginStatus::Connected, $connected->status);
        self::assertStringContainsString('hhtoken', $connected->storageState);
        self::assertNotNull($connected->expiresAt);

        $needsCode = $client->loginWithPassword(ContactType::Phone, '+79990000000', 'needs-code');
        self::assertSame(PasswordLoginStatus::CodeRequired, $needsCode->status);
        self::assertNotSame('', $needsCode->loginState);
        self::assertSame(PasswordLoginStatus::InvalidCredentials, $client->loginWithPassword(ContactType::Phone, '+79990000000', 'wrong')->status);
        self::assertSame(PasswordLoginStatus::Captcha, $client->loginWithPassword(ContactType::Phone, '+79990000000', 'captcha')->status);
        self::assertSame(PasswordLoginStatus::Unavailable, $client->loginWithPassword(ContactType::Phone, '+79990000002', 'x')->status);
    }

    /**
     * Отправка отклика: все исходы схемы разбираются клиентом в свои состояния; номер переписки доходит.
     *
     * @return void
     */
    public function testReplyClientAgainstStubProcess(): void
    {
        $client = new SidecarHhReplyClient(new SidecarHttpClient(HttpClient::create(), new InMemoryCircuitBreaker(), $this->sidecarUrl));
        $send = fn (string $suffix): HhReplyOutcome => $client->send(new HhReplyRequest(self::STORAGE_STATE, 'https://hh.ru/vacancy/' . $suffix, 'Письмо', 'resume-1'));

        $sent = $send('100500');
        self::assertSame(HhReplyStatus::Sent, $sent->status);
        self::assertSame('stub-neg-100500', $sent->negotiationId);
        self::assertSame(HhReplyStatus::Duplicate, $send('dup')->status);
        self::assertSame(HhReplyStatus::LimitReached, $send('limit')->status);
        self::assertSame(HhReplyStatus::Captcha, $send('captcha')->status);
        self::assertSame(HhReplyStatus::AuthExpired, $send('expired')->status);
        self::assertSame(HhReplyStatus::TemporaryFailure, $send('boom')->status);
    }

    /**
     * Переписка: сообщения с авторами и временем разобраны; капча, устаревший вход и сбой — свои исходы.
     *
     * @return void
     */
    public function testNegotiationsClientAgainstStubProcess(): void
    {
        $client = new SidecarNegotiationsClient(new SidecarHttpClient(HttpClient::create(), new InMemoryCircuitBreaker(), $this->sidecarUrl));

        $fetched = $client->fetchMessages(self::STORAGE_STATE, '555');
        self::assertSame(NegotiationFetchStatus::Ok, $fetched->status);
        self::assertSame([MessageSender::Applicant, MessageSender::Employer], array_map(static fn ($message): MessageSender => $message->sender, $fetched->messages));
        self::assertSame('555-2', $fetched->messages[1]->hhMessageId);
        self::assertSame([], $client->fetchMessages(self::STORAGE_STATE, 'empty')->messages);
        self::assertSame(NegotiationFetchStatus::Captcha, $client->fetchMessages(self::STORAGE_STATE, 'captcha')->status);
        self::assertSame(NegotiationFetchStatus::AuthExpired, $client->fetchMessages(self::STORAGE_STATE, 'expired')->status);
        self::assertSame(NegotiationFetchStatus::TemporaryFailure, $client->fetchMessages(self::STORAGE_STATE, 'boom')->status);
    }

    /**
     * Резюме: список разобран клиентом, вход устарел и сбой — свои исходы.
     *
     * @return void
     */
    public function testResumesClientAgainstStubProcess(): void
    {
        $client = new SidecarHhResumesClient(new SidecarHttpClient(HttpClient::create(), new InMemoryCircuitBreaker(), $this->sidecarUrl));

        $fetched = $client->fetchResumes(self::STORAGE_STATE);
        self::assertSame(HhResumesFetchStatus::Ok, $fetched->status);
        self::assertSame(['stub-resume-1'], array_map(static fn ($resume): string => $resume->hhResumeId, $fetched->resumes));
        self::assertSame(HhResumesFetchStatus::AuthExpired, $client->fetchResumes('{"expired":true}')->status);
    }
}
