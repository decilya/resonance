import assert from 'node:assert/strict';
import http from 'node:http';
import type {AddressInfo} from 'node:net';
import {after, before, describe, it} from 'node:test';
import {createApp} from '../app.js';
import {AuthExpiredError, CaptchaDetectedError, StepFailedError} from '../errors.js';
import type {HhDriver} from '../hh/driver.js';
import {StubDriver} from '../hh/stubDriver.js';
import {ContextLimiter} from '../limiter.js';
import {loadSchema, violations} from './schema.js';
import {SilentNotifier} from './silentNotifier.js';

/** Запускает процесс на свободном порту и возвращает вызов метода и функцию остановки. */
async function startServer(driver: HhDriver, limiter = new ContextLimiter(2), notifier = new SilentNotifier(), timeouts = {auth: 5_000, request: 5_000}) {
    const server = http.createServer(createApp(driver, limiter, notifier, timeouts));
    await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve));
    const port = (server.address() as AddressInfo).port;
    const post = async (path: string, body: unknown) => {
        const response = await fetch(`http://127.0.0.1:${port}${path}`, {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body)});

        return {status: response.status, body: await response.json() as Record<string, unknown>};
    };

    return {post, notifier, port, stop: () => new Promise<void>((resolve) => server.close(() => resolve()))};
}

const storage = '{"cookies":[]}';

describe('контракт HTTP-слоя с заглушкой драйвера (схемы docs/schemas/sidecar)', () => {
    let server: Awaited<ReturnType<typeof startServer>>;
    before(async () => { server = await startServer(new StubDriver()); });
    after(async () => { await server.stop(); });

    /** Проверяет, что запрос и ответ соответствуют схемам, и возвращает ответ. */
    async function call(path: string, body: unknown, requestSchema: ReturnType<typeof loadSchema>, responseSchema: ReturnType<typeof loadSchema>) {
        assert.deepEqual(violations(body, requestSchema), [], 'запрос теста не соответствует схеме');
        const answer = await server.post(path, body);
        assert.equal(answer.status, 200);
        assert.deepEqual(violations(answer.body, responseSchema), [], `ответ ${path} не соответствует схеме`);

        return answer.body;
    }

    it('/auth/start: код отправлен, капча, ошибка', async () => {
        const request = loadSchema('auth.schema.json', 'POST /auth/start', 'request');
        const response = loadSchema('auth.schema.json', 'POST /auth/start', 'response');

        const sent = await call('/auth/start', {contactType: 'phone', contactValue: '+79990000000'}, request, response);
        assert.equal(sent['status'], 'code_sent');
        assert.equal(typeof sent['loginState'], 'string');
        assert.equal((await call('/auth/start', {contactType: 'phone', contactValue: '+79990000001'}, request, response))['status'], 'captcha');
        assert.equal((await call('/auth/start', {contactType: 'email', contactValue: 'a@b.c0002'}, request, response))['status'], 'error');
    });

    it('/auth/verify: подключено с данными браузера, неверный код, капча', async () => {
        const request = loadSchema('auth.schema.json', 'POST /auth/verify', 'request');
        const response = loadSchema('auth.schema.json', 'POST /auth/verify', 'response');
        const base = {contactType: 'phone', contactValue: '+79990000000', loginState: 'state'};

        const connected = await call('/auth/verify', {...base, code: '000000'}, request, response);
        assert.equal(connected['status'], 'connected');
        assert.equal(typeof connected['storageState'], 'string');
        assert.equal(typeof connected['expiresAt'], 'string');
        assert.equal((await call('/auth/verify', {...base, code: '111111'}, request, response))['status'], 'invalid_code');
        assert.equal((await call('/auth/verify', {...base, code: '222222'}, request, response))['status'], 'captcha');
    });

    it('/auth/login: вход по паролю, нужен код, неверный пароль, капча, ошибка; пароль не возвращается', async () => {
        const request = loadSchema('auth.schema.json', 'POST /auth/login', 'request');
        const response = loadSchema('auth.schema.json', 'POST /auth/login', 'response');
        const login = (password: string, contactValue = '+79990000000') => call('/auth/login', {contactType: 'phone', contactValue, password}, request, response);

        const connected = await login('correct-password');
        assert.equal(connected['status'], 'connected');
        assert.equal(typeof connected['storageState'], 'string');
        assert.doesNotMatch(JSON.stringify(connected), /correct-password/);
        const needsCode = await login('needs-code');
        assert.equal(needsCode['status'], 'code_required');
        assert.equal(typeof needsCode['loginState'], 'string');
        assert.equal((await login('wrong'))['status'], 'invalid_credentials');
        assert.equal((await login('captcha'))['status'], 'captcha');
        assert.equal((await login('x', '+79990000002'))['status'], 'error');
    });

    it('/auth/check: ok, вход устарел, ошибка', async () => {
        const request = loadSchema('auth.schema.json', 'POST /auth/check', 'request');
        const response = loadSchema('auth.schema.json', 'POST /auth/check', 'response');

        assert.equal((await call('/auth/check', {storageState: storage}, request, response))['status'], 'ok');
        assert.equal((await call('/auth/check', {storageState: '{"expired":true}'}, request, response))['status'], 'auth_expired');
        assert.equal((await call('/auth/check', {storageState: '{"broken":true}'}, request, response))['status'], 'error');
    });

    it('/replies/send: отправлено с номером переписки, повтор, предел, капча, вход устарел, ошибка', async () => {
        const request = loadSchema('send-reply.schema.json', 'request');
        const response = loadSchema('send-reply.schema.json', 'response');
        const send = (suffix: string, hhResumeId: string | null = null) =>
            call('/replies/send', {storageState: storage, vacancyUrl: `https://hh.ru/vacancy/${suffix}`, letterText: 'Письмо', hhResumeId}, request, response);

        const sent = await send('100500', 'resume-1');
        assert.equal(sent['status'], 'sent');
        assert.equal(sent['negotiationId'], 'stub-neg-100500');
        assert.equal((await send('dup'))['status'], 'duplicate');
        assert.equal((await send('limit'))['status'], 'limit');
        assert.equal((await send('captcha'))['status'], 'captcha');
        assert.equal((await send('expired'))['status'], 'auth_expired');
        assert.equal((await send('boom'))['status'], 'error');
    });

    it('/negotiations/messages: сообщения всех авторов, пустая переписка, капча, вход устарел, ошибка', async () => {
        const request = loadSchema('negotiation-messages.schema.json', 'request');
        const response = loadSchema('negotiation-messages.schema.json', 'response');
        const fetchMessages = (hhNegotiationId: string) => call('/negotiations/messages', {storageState: storage, hhNegotiationId}, request, response);

        const messages = (await fetchMessages('555'))['messages'] as Array<{from: string}>;
        assert.deepEqual(messages.map((message) => message.from), ['applicant', 'employer']);
        assert.deepEqual((await fetchMessages('empty'))['messages'], []);
        assert.equal((await fetchMessages('captcha'))['status'], 'captcha');
        assert.equal((await fetchMessages('expired'))['status'], 'auth_expired');
        assert.equal((await fetchMessages('boom'))['status'], 'error');
    });

    it('/resumes/list: список резюме и устаревший вход', async () => {
        const request = loadSchema('resumes.schema.json', 'request');
        const response = loadSchema('resumes.schema.json', 'response');

        const resumes = (await call('/resumes/list', {storageState: storage}, request, response))['resumes'] as unknown[];
        assert.equal(resumes.length, 1);
        assert.equal((await call('/resumes/list', {storageState: '{"expired":true}'}, request, response))['status'], 'auth_expired');
    });

    it('неверная форма запроса — 400 без обращения к драйверу; чужой путь — 404; не POST — 405', async () => {
        assert.equal((await server.post('/replies/send', {storageState: storage})).status, 400);
        assert.equal((await server.post('/replies/send', {storageState: storage, vacancyUrl: 'не адрес', letterText: 'x', hhResumeId: null})).status, 400);
        assert.equal((await server.post('/replies/send', {storageState: storage, vacancyUrl: 'https://hh.ru/vacancy/1', letterText: 'x', hhResumeId: null, лишнее: 1})).status, 400);
        assert.equal((await server.post('/auth/start', {contactType: 'fax', contactValue: '1'})).status, 400);
        assert.equal((await server.post('/no/such', {})).status, 404);
        assert.equal((await fetch(`http://127.0.0.1:${server.port}/auth/start`)).status, 405);
    });

    it('/health отвечает без обращения к браузеру', async () => {
        const answer = await fetch(`http://127.0.0.1:${server.port}/health`);

        assert.equal(answer.status, 200);
        assert.equal(((await answer.json()) as {status: string}).status, 'ok');
    });
});

describe('сбои драйвера переводятся в ответы по схеме', () => {
    /** Драйвер, который на любое обращение бросает заданное исключение. */
    function failing(failure: Error): HhDriver {
        const fail = async (): Promise<never> => { throw failure; };

        return {startLogin: fail, verifyLogin: fail, loginWithPassword: fail, checkSession: fail, sendReply: fail, fetchNegotiationMessages: fail, fetchResumes: fail};
    }
    const sendBody = {storageState: storage, vacancyUrl: 'https://hh.ru/vacancy/1', letterText: 'x', hhResumeId: null};

    it('капча → status captcha; вход устарел → auth_expired; на /auth/check капча — ошибка, а не captcha', async () => {
        const captcha = await startServer(failing(new CaptchaDetectedError()));
        assert.equal((await captcha.post('/replies/send', sendBody)).body['status'], 'captcha');
        assert.equal((await captcha.post('/auth/start', {contactType: 'phone', contactValue: '1'})).body['status'], 'captcha');
        assert.equal((await captcha.post('/auth/check', {storageState: storage})).body['status'], 'error');
        await captcha.stop();

        const expired = await startServer(failing(new AuthExpiredError()));
        assert.equal((await expired.post('/replies/send', sendBody)).body['status'], 'auth_expired');
        assert.equal((await expired.post('/auth/check', {storageState: storage})).body['status'], 'auth_expired');
        // У входа нет статуса «вход устарел»: это ошибка процесса.
        assert.equal((await expired.post('/auth/start', {contactType: 'phone', contactValue: '1'})).body['status'], 'error');
        await expired.stop();
    });

    it('сломанный шаг → status error с названием шага и уведомление владельцу; текст письма и данные входа в ответ не попадают', async () => {
        const server = await startServer(failing(new StepFailedError('отправка отклика', 'элемент не найден')));

        const answer = await server.post('/replies/send', {...sendBody, letterText: 'СЕКРЕТНОЕ-ПИСЬМО'});

        assert.equal(answer.status, 200);
        assert.equal(answer.body['status'], 'error');
        assert.match(String(answer.body['message']), /отправка отклика/);
        assert.equal(server.notifier.sent.length, 1);
        assert.doesNotMatch(JSON.stringify(answer.body) + server.notifier.sent.join(), /СЕКРЕТНОЕ-ПИСЬМО/);
        await server.stop();
    });

    it('непредвиденное исключение → error без текста исключения в ответе', async () => {
        const server = await startServer(failing(new Error('внутреннее: пароль=hunter2')));

        const answer = await server.post('/replies/send', sendBody);

        assert.equal(answer.body['status'], 'error');
        assert.doesNotMatch(JSON.stringify(answer.body), /hunter2/);
        await server.stop();
    });

    it('зависший сценарий → error по таймауту, уведомление; место в ограничителе занято до конца работы', async () => {
        const limiter = new ContextLimiter(2);
        let release: () => void = () => undefined;
        const hanging: HhDriver = {
            ...failing(new Error('не используется')),
            sendReply: () => new Promise((resolve) => { release = () => resolve({status: 'sent'}); }),
        };
        const server = await startServer(hanging, limiter, new SilentNotifier(), {auth: 100, request: 100});

        const answer = await server.post('/replies/send', sendBody);

        assert.equal(answer.body['status'], 'error');
        assert.match(String(answer.body['message']), /время/);
        assert.equal(server.notifier.sent.length, 1);
        assert.equal(limiter.activeCount, 1, 'окружение ещё не закрыто — место не освобождается');
        release();
        await new Promise((resolve) => setTimeout(resolve, 20));
        assert.equal(limiter.activeCount, 0);
        await server.stop();
    });

    it('одновременно в работе не больше двух окружений', async () => {
        let running = 0;
        let maxRunning = 0;
        const slow: HhDriver = {
            ...failing(new Error('не используется')),
            checkSession: async () => {
                running += 1;
                maxRunning = Math.max(maxRunning, running);
                await new Promise((resolve) => setTimeout(resolve, 30));
                running -= 1;

                return {status: 'ok'};
            },
        };
        const server = await startServer(slow);

        const answers = await Promise.all([1, 2, 3, 4].map(() => server.post('/auth/check', {storageState: storage})));

        assert.deepEqual(answers.map((answer) => answer.body['status']), ['ok', 'ok', 'ok', 'ok']);
        assert.equal(maxRunning, 2);
        await server.stop();
    });
});
