import assert from 'node:assert/strict';
import http from 'node:http';
import type {AddressInfo} from 'node:net';
import {after, before, describe, it} from 'node:test';
import {createApp} from '../app.js';
import {PlaywrightDriver} from '../hh/playwrightDriver.js';
import {loadSelectors} from '../hh/selectors.js';
import {ContextLimiter} from '../limiter.js';
import {SilentNotifier} from './silentNotifier.js';

/**
 * Сквозной тест в настоящем Chromium против страниц hh-stub (HH_BASE_URL, например http://hh-stub).
 * Запускается отдельно (`make sidecar-e2e`): нужны браузер и работающая заглушка, поэтому в обычный `npm test` не входит.
 */
describe('PlaywrightDriver в Chromium против hh-stub', () => {
    const driver = new PlaywrightDriver(loadSelectors('stub'));
    const server = http.createServer(createApp(driver, new ContextLimiter(2), new SilentNotifier()));
    let baseUrl = '';
    const vacancy = (query = '') => `${process.env['HH_BASE_URL']}/vacancy/100500${query}`;

    before(async () => {
        await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve));
        baseUrl = `http://127.0.0.1:${(server.address() as AddressInfo).port}`;
    });
    after(async () => {
        await new Promise<void>((resolve) => server.close(() => resolve()));
        await driver.close();
    });

    const post = async (path: string, body: unknown) =>
        (await (await fetch(baseUrl + path, {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body)})).json()) as Record<string, any>;

    it('вход по паролю: вход, дополнительный код, неверный пароль, капча; пароль нигде не возвращается', async () => {
        const login = (password: string) => post('/auth/login', {contactType: 'phone', contactValue: '+79990000000', password});

        const connected = await login('correct-password');
        assert.equal(connected['status'], 'connected');
        assert.match(connected['storageState'] as string, /hhtoken/);
        assert.doesNotMatch(JSON.stringify(connected), /correct-password/);
        const needsCode = await login('needs-code');
        assert.equal(needsCode['status'], 'code_required');
        assert.equal((await post('/auth/verify', {contactType: 'phone', contactValue: '+79990000000', loginState: needsCode['loginState'], code: '000000'}))['status'], 'connected');
        assert.equal((await login('wrong'))['status'], 'invalid_credentials');
        assert.equal((await login('captcha'))['status'], 'captcha');
    });

    it('вход по коду, проверка входа, отклик, переписка и резюме', async () => {
        const contact = {contactType: 'phone', contactValue: '+79990000000'};
        const started = await post('/auth/start', contact);
        assert.equal(started['status'], 'code_sent');
        assert.equal((await post('/auth/start', {...contact, contactValue: '+79990000001'}))['status'], 'captcha');

        assert.equal((await post('/auth/verify', {...contact, loginState: started['loginState'], code: '111111'}))['status'], 'invalid_code');
        const connected = await post('/auth/verify', {...contact, loginState: started['loginState'], code: '000000'});
        assert.equal(connected['status'], 'connected');
        assert.equal(typeof connected['expiresAt'], 'string');
        const storageState = connected['storageState'] as string;

        assert.equal((await post('/auth/check', {storageState}))['status'], 'ok');
        assert.equal((await post('/auth/check', {storageState: '{"cookies":[],"origins":[]}'}))['status'], 'auth_expired');

        const reply = (query = '') => post('/replies/send', {storageState, vacancyUrl: vacancy(query), letterText: 'Письмо', hhResumeId: 'stub-resume-1'});
        const sent = await reply();
        assert.equal(sent['status'], 'sent');
        assert.equal(sent['negotiationId'], '777');
        assert.equal((await reply('?state=applied'))['status'], 'duplicate');
        assert.equal((await reply('?state=limit'))['status'], 'limit');
        assert.equal((await reply('?state=captcha'))['status'], 'captcha');

        const messages = (await post('/negotiations/messages', {storageState, hhVacancyId: '100500'}))['messages'] as Array<{from: string; id: string}>;
        assert.deepEqual(messages.map((message) => [message.id, message.from]), [['1', 'applicant'], ['2', 'bot'], ['3', 'employer']]);
        assert.deepEqual((await post('/negotiations/messages', {storageState, hhVacancyId: '999'}))['messages'], [], 'чата по отклику ещё нет');
        assert.equal((await post('/negotiations/messages', {storageState: '{"cookies":[],"origins":[]}', hhVacancyId: '100500'}))['status'], 'auth_expired');
        const resumes = (await post('/resumes/list', {storageState}))['resumes'] as Array<{hhResumeId: string}>;
        assert.deepEqual(resumes.map((resume) => resume.hhResumeId), ['stub-resume-1']);
    });
});
