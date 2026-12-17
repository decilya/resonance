import http from 'node:http';
import {AUTH_TIMEOUT_MS, MAX_BODY_BYTES, REQUEST_TIMEOUT_MS} from './config.js';
import {AuthExpiredError, CaptchaDetectedError, InvalidRequestError, StepFailedError} from './errors.js';
import type {HhDriver} from './hh/driver.js';
import type {ContextLimiter} from './limiter.js';
import type {StepFailureNotifier} from './notifier.js';
import {
    parseCheckSession, parseNegotiationMessages, parseResumes, parseSendReply, parseStartLogin, parseVerifyLogin,
} from './validation.js';
import type {
    CheckSessionResponse, NegotiationMessagesResponse, ResumesResponse, SendReplyResponse, StartLoginResponse, VerifyLoginResponse,
} from './domain.js';

/** Что умеет сказать об исходе endpoint: у `/auth/check` нет «капчи», у `/auth/start` нет «вход устарел». */
interface Fallbacks<T> {
    captcha: T | null;
    authExpired: T | null;
    error: (message: string) => T;
}

type Route = (body: unknown) => Promise<unknown>;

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

            return guarded('auth/start', timeouts.auth, startFallbacks, () => driver.startLogin(request));
        }],
        ['/auth/verify', (body) => {
            const request = parseVerifyLogin(body);

            return guarded('auth/verify', timeouts.auth, verifyFallbacks, () => driver.verifyLogin(request));
        }],
        ['/auth/check', (body) => {
            const request = parseCheckSession(body);

            return guarded('auth/check', timeouts.auth, checkFallbacks, () => driver.checkSession(request));
        }],
        ['/replies/send', (body) => {
            const request = parseSendReply(body);

            return guarded('replies/send', timeouts.request, sendFallbacks, () => driver.sendReply(request));
        }],
        ['/negotiations/messages', (body) => {
            const request = parseNegotiationMessages(body);

            return guarded('negotiations/messages', timeouts.request, messagesFallbacks, () => driver.fetchNegotiationMessages(request));
        }],
        ['/resumes/list', (body) => {
            const request = parseResumes(body);

            return guarded('resumes/list', timeouts.request, resumesFallbacks, () => driver.fetchResumes(request));
        }],
    ]);

    /** Выполняет сценарий в отведённом окружении и переводит исключения драйвера в ответы по схеме. */
    async function guarded<T>(endpoint: string, timeoutMs: number, fallbacks: Fallbacks<T>, scenario: () => Promise<T>): Promise<T> {
        let timer: NodeJS.Timeout | undefined;
        const timeout = new Promise<'timeout'>((resolve) => {
            timer = setTimeout(() => resolve('timeout'), timeoutMs);
        });
        try {
            const outcome = await Promise.race([limiter.run(scenario), timeout]);
            if (outcome === 'timeout') {
                await notifier.notify(`Браузерный процесс: ${endpoint} не уложился в ${timeoutMs / 1000} с`);
                return fallbacks.error(`Превышено время ожидания ${timeoutMs / 1000} с`);
            }
            return outcome;
        } catch (failure) {
            if (failure instanceof InvalidRequestError) {
                throw failure;
            }
            if (failure instanceof CaptchaDetectedError) {
                return fallbacks.captcha ?? fallbacks.error(failure.message);
            }
            if (failure instanceof AuthExpiredError) {
                return fallbacks.authExpired ?? fallbacks.error(failure.message);
            }
            const message = failure instanceof StepFailedError ? failure.message : 'Непредвиденный сбой браузерного процесса';
            console.error(`Сбой ${endpoint}:`, failure instanceof Error ? failure.message : failure);
            await notifier.notify(`Браузерный процесс: сбой ${endpoint}. ${message}`);
            return fallbacks.error(message);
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

const startFallbacks: Fallbacks<StartLoginResponse> = {captcha: {status: 'captcha'}, authExpired: null, error: (message) => ({status: 'error', message})};
const verifyFallbacks: Fallbacks<VerifyLoginResponse> = {captcha: {status: 'captcha'}, authExpired: null, error: (message) => ({status: 'error', message})};
const checkFallbacks: Fallbacks<CheckSessionResponse> = {captcha: null, authExpired: {status: 'auth_expired'}, error: (message) => ({status: 'error', message})};
const sendFallbacks: Fallbacks<SendReplyResponse> = {captcha: {status: 'captcha'}, authExpired: {status: 'auth_expired'}, error: (message) => ({status: 'error', message})};
const messagesFallbacks: Fallbacks<NegotiationMessagesResponse> = {captcha: {status: 'captcha'}, authExpired: {status: 'auth_expired'}, error: (message) => ({status: 'error', message})};
const resumesFallbacks: Fallbacks<ResumesResponse> = {captcha: {status: 'captcha'}, authExpired: {status: 'auth_expired'}, error: (message) => ({status: 'error', message})};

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
