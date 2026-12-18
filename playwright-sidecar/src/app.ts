import http from 'node:http';
import {AUTH_TIMEOUT_MS, MAX_BODY_BYTES, REQUEST_TIMEOUT_MS} from './config.js';
import {AuthExpiredError, CaptchaDetectedError, InvalidRequestError, StepFailedError} from './errors.js';
import type {HhDriver} from './hh/driver.js';
import type {ContextLimiter} from './limiter.js';
import type {StepFailureNotifier} from './notifier.js';
import {
    parseCheckSession, parseNegotiationMessages, parsePasswordLogin, parseResumes, parseSendReply, parseStartLogin, parseVerifyLogin,
} from './validation.js';
import type {
    CheckSessionResponse, NegotiationMessagesResponse, PasswordLoginResponse, ResumesResponse, SendReplyResponse, StartLoginResponse, VerifyLoginResponse,
} from './domain.js';

/**
 * Как метод отвечает на «капчу», «вход устарел» и сбой. У каждого метода в схеме свой перечень статусов:
 * у `/auth/check` нет «капчи», у `/auth/start` нет «вход устарел» — там такой исход становится ошибкой с понятным текстом.
 */
interface Outcomes<T> {
    captcha: (message: string) => T;
    authExpired: (message: string) => T;
    error: (message: string) => T;
}

type Route = (body: unknown) => Promise<unknown>;

/** Признак «время вышло» в гонке со сценарием: отдельное значение, которое не спутать с ответом драйвера. */
const TIMED_OUT = Symbol('timed out');

/**
 * HTTP-слой процесса (TZ 13). Не хранит состояния между обращениями: данные входа приходят в каждом запросе.
 * Не более N окружений одновременно (ограничитель), таймауты 30/60 секунд, капча и устаревший вход — признаками
 * в ответе, сломанный шаг — ответом `error` и уведомлением владельцу.
 */
export function createApp(
    driver: HhDriver,
    limiter: ContextLimiter,
    notifier: StepFailureNotifier,
    timeouts: {auth: number; request: number} = {auth: AUTH_TIMEOUT_MS, request: REQUEST_TIMEOUT_MS},
): http.RequestListener {
    const routes = new Map<string, Route>([
        ['/auth/start', (body) => {
            const request = parseStartLogin(body);

            return guarded('auth/start', timeouts.auth, startOutcomes, () => driver.startLogin(request));
        }],
        ['/auth/verify', (body) => {
            const request = parseVerifyLogin(body);

            return guarded('auth/verify', timeouts.auth, verifyOutcomes, () => driver.verifyLogin(request));
        }],
        ['/auth/login', (body) => {
            const request = parsePasswordLogin(body);

            return guarded('auth/login', timeouts.auth, passwordOutcomes, () => driver.loginWithPassword(request));
        }],
        ['/auth/check', (body) => {
            const request = parseCheckSession(body);

            return guarded('auth/check', timeouts.auth, checkOutcomes, () => driver.checkSession(request));
        }],
        ['/replies/send', (body) => {
            const request = parseSendReply(body);

            return guarded('replies/send', timeouts.request, sendOutcomes, () => driver.sendReply(request));
        }],
        ['/negotiations/messages', (body) => {
            const request = parseNegotiationMessages(body);

            return guarded('negotiations/messages', timeouts.request, messagesOutcomes, () => driver.fetchNegotiationMessages(request));
        }],
        ['/resumes/list', (body) => {
            const request = parseResumes(body);

            return guarded('resumes/list', timeouts.request, resumesOutcomes, () => driver.fetchResumes(request));
        }],
    ]);

    /** Выполняет сценарий в отведённом окружении и переводит исключения драйвера в ответы по схеме. */
    async function guarded<T>(endpoint: string, timeoutMs: number, outcomes: Outcomes<T>, scenario: () => Promise<T>): Promise<T> {
        let timer: NodeJS.Timeout | undefined;
        const timedOut = new Promise<typeof TIMED_OUT>((resolve) => {
            timer = setTimeout(() => resolve(TIMED_OUT), timeoutMs);
        });
        try {
            const outcome = await Promise.race([limiter.run(scenario), timedOut]);
            if (outcome === TIMED_OUT) {
                await notifier.notify(`Браузерный процесс: ${endpoint} не уложился в ${timeoutMs / 1000} с`);
                return outcomes.error(`Превышено время ожидания ${timeoutMs / 1000} с`);
            }
            return outcome;
        } catch (failure) {
            if (failure instanceof CaptchaDetectedError) {
                return outcomes.captcha(failure.message);
            }
            if (failure instanceof AuthExpiredError) {
                return outcomes.authExpired(failure.message);
            }
            const message = failure instanceof StepFailedError ? failure.message : 'Непредвиденный сбой браузерного процесса';
            console.error(`Сбой ${endpoint}:`, failure instanceof Error ? failure.message : failure);
            await notifier.notify(`Браузерный процесс: сбой ${endpoint}. ${message}`);
            return outcomes.error(message);
        } finally {
            clearTimeout(timer);
        }
    }

    return async (request, response) => {
        response.setHeader('Content-Type', 'application/json; charset=utf-8');
        const path = (request.url ?? '').split('?')[0] ?? '';
        if (path === '/health') {
            respond(response, 200, {status: 'ok', activeContexts: limiter.activeCount});
            return;
        }
        const route = routes.get(path);
        if (route === undefined) {
            respond(response, 404, {error: {code: 'not_found', message: 'Нет такого метода'}});
            return;
        }
        if (request.method !== 'POST') {
            respond(response, 405, {error: {code: 'method_not_allowed', message: 'Метод принимает только POST'}});
            return;
        }
        try {
            respond(response, 200, await route(await readJson(request)));
        } catch (failure) {
            if (failure instanceof InvalidRequestError) {
                respond(response, 400, {error: {code: 'invalid_request', message: failure.message}});
                return;
            }
            console.error('Необработанный сбой:', failure instanceof Error ? failure.message : failure);
            respond(response, 500, {error: {code: 'internal', message: 'Внутренняя ошибка'}});
        }
    };
}

const errorOutcome = (message: string) => ({status: 'error' as const, message});
const startOutcomes: Outcomes<StartLoginResponse> = {captcha: () => ({status: 'captcha'}), authExpired: errorOutcome, error: errorOutcome};
const verifyOutcomes: Outcomes<VerifyLoginResponse> = {captcha: () => ({status: 'captcha'}), authExpired: errorOutcome, error: errorOutcome};
const passwordOutcomes: Outcomes<PasswordLoginResponse> = {captcha: () => ({status: 'captcha'}), authExpired: errorOutcome, error: errorOutcome};
const checkOutcomes: Outcomes<CheckSessionResponse> = {captcha: errorOutcome, authExpired: () => ({status: 'auth_expired'}), error: errorOutcome};
const sendOutcomes: Outcomes<SendReplyResponse> = {captcha: () => ({status: 'captcha'}), authExpired: () => ({status: 'auth_expired'}), error: errorOutcome};
const messagesOutcomes: Outcomes<NegotiationMessagesResponse> = {captcha: () => ({status: 'captcha'}), authExpired: () => ({status: 'auth_expired'}), error: errorOutcome};
const resumesOutcomes: Outcomes<ResumesResponse> = {captcha: () => ({status: 'captcha'}), authExpired: () => ({status: 'auth_expired'}), error: errorOutcome};

function respond(response: http.ServerResponse, status: number, body: unknown): void {
    response.writeHead(status);
    response.end(JSON.stringify(body));
}

/** Читает тело запроса как JSON с ограничением размера. */
async function readJson(request: http.IncomingMessage): Promise<unknown> {
    const chunks: Buffer[] = [];
    let size = 0;
    for await (const chunk of request) {
        const part = chunk as Buffer;
        size += part.length;
        if (size > MAX_BODY_BYTES) {
            throw new InvalidRequestError('Тело запроса слишком велико');
        }
        chunks.push(part);
    }
    try {
        return JSON.parse(Buffer.concat(chunks).toString('utf8'));
    } catch {
        throw new InvalidRequestError('Тело запроса не JSON');
    }
}
