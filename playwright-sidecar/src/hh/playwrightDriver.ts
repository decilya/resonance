import {chromium, type Browser, type BrowserContext, type Page} from 'playwright';
import {
    BROWSER_LOCALE, BROWSER_TIMEZONE, HUMAN_PAUSE_MAX_MS, HUMAN_PAUSE_MIN_MS, REQUEST_TIMEOUT_MS, USER_AGENT, VIEWPORT, hhBaseUrl,
} from '../config.js';
import type {
    CheckSessionRequest, CheckSessionResponse, MessageSender, NegotiationMessage, NegotiationMessagesRequest, NegotiationMessagesResponse,
    PasswordLoginRequest, PasswordLoginResponse, ResumeInfo, ResumesRequest, ResumesResponse, SendReplyRequest, SendReplyResponse, StartLoginRequest, StartLoginResponse,
    VerifyLoginRequest, VerifyLoginResponse,
} from '../domain.js';
import {AuthExpiredError, CaptchaDetectedError, StepFailedError} from '../errors.js';
import type {HhDriver} from './driver.js';
import type {Selectors} from './selectors.js';

/** Сколько ждать появления обязательного элемента страницы, миллисекунд. */
const ELEMENT_TIMEOUT_MS = 10_000;

/** Сколько ждать признак «вход выполнен» после загрузки страницы: меню отрисовывается скриптом, а не сразу. */
const LOGGED_IN_TIMEOUT_MS = 8_000;

/**
 * Драйвер на Playwright (Chromium). Для каждого обращения создаётся отдельное окружение из переданных данных входа
 * и закрывается после; между действиями выдерживаются человеческие паузы 300–900 мс. Адреса элементов берутся из
 * `selectors.json`. ВАЖНО: сценарии не запускались ни против настоящего hh.ru, ни против заглушки (в образе нет браузера).
 */
export class PlaywrightDriver implements HhDriver {
    private browser: Browser | null = null;

    constructor(private readonly selectors: Selectors) {}

    async startLogin(request: StartLoginRequest): Promise<StartLoginResponse> {
        return this.withContext(undefined, async (context, page) => {
            await this.open(page, this.url(this.selectors.urls.login));
            await this.passAccountTypeStep(page);
            await this.chooseContactType(page, request.contactType);
            await this.fill(page, this.selectors.login.contactInput, this.contactFieldValue(request.contactType, request.contactValue), 'ввод телефона или почты');
            await this.click(page, this.selectors.login.requestCodeButton, 'запрос кода');
            const shown = await this.firstVisible(page, {codeInput: this.selectors.login.codeInput, captcha: this.selectors.captcha});
            if (shown === 'captcha') {
                throw new CaptchaDetectedError();
            }
            if (shown === null) {
                throw new StepFailedError('появление поля кода', `элемент ${this.selectors.login.codeInput} не появился`);
            }

            return {status: 'code_sent', loginState: await this.encodeLoginState(context)};
        });
    }

    async verifyLogin(request: VerifyLoginRequest): Promise<VerifyLoginResponse> {
        const pendingState = this.decodeLoginState(request.loginState);
        if (pendingState === null) {
            return {status: 'error', message: 'Состояние входа повреждено: запросите код заново'};
        }

        return this.withContext(pendingState, async (context, page) => {
            await this.open(page, this.url(this.selectors.urls.login));
            await this.passAccountTypeStep(page);
            // Если страница не вернула поле кода, незавершённого входа на стороне hh.ru больше нет. Запрашивать код заново
            // здесь нельзя: это отправило бы второе сообщение и обесценило первое.
            if (!(await this.appearsWithin(page, this.selectors.login.codeInput, ELEMENT_TIMEOUT_MS))) {
                return {status: 'error', message: 'Ожидающий ввода кода вход не восстановился: запросите код заново'};
            }
            await this.fill(page, this.selectors.login.codeInput, request.code, 'ввод кода');
            await this.click(page, this.selectors.login.submitCodeButton, 'отправка кода');
            const outcome = await this.firstVisible(page, {
                loggedIn: this.selectors.loggedIn,
                codeError: this.selectors.login.codeError,
                captcha: this.selectors.captcha,
            });
            if (outcome === 'captcha') {
                throw new CaptchaDetectedError();
            }
            if (outcome === 'codeError') {
                return {status: 'invalid_code'};
            }
            if (outcome === null) {
                throw new StepFailedError('результат ввода кода', 'не появились ни признак входа, ни сообщение об ошибке');
            }

            return this.connectedResult(context);
        });
    }

    async loginWithPassword(request: PasswordLoginRequest): Promise<PasswordLoginResponse> {
        return this.withContext(undefined, async (context, page) => {
            const login = this.selectors.login;
            await this.open(page, this.url(this.selectors.urls.login));
            await this.passAccountTypeStep(page);
            await this.chooseContactType(page, request.contactType);
            await this.fill(page, login.contactInput, this.contactFieldValue(request.contactType, request.contactValue), 'ввод телефона или почты');
            await this.click(page, login.passwordTab, 'выбор входа по паролю');
            await this.fill(page, login.passwordInput, request.password, 'ввод пароля');
            await this.click(page, login.passwordSubmitButton, 'отправка пароля');

            const outcome = await this.firstVisible(page, {
                loggedIn: this.selectors.loggedIn,
                passwordError: login.passwordError,
                codeInput: login.codeInput,
                captcha: this.selectors.captcha,
            });
            if (outcome === 'captcha') {
                throw new CaptchaDetectedError();
            }
            if (outcome === 'passwordError') {
                return {status: 'invalid_credentials'};
            }
            if (outcome === 'codeInput') {
                // hh.ru дополнительно просит код: незавершённый вход передаётся как при обычном входе по коду.
                return {status: 'code_required', loginState: await this.encodeLoginState(context)};
            }
            if (outcome === null) {
                throw new StepFailedError('результат входа по паролю', 'не появились ни признак входа, ни сообщение об ошибке');
            }

            return this.connectedResult(context);
        });
    }

    async checkSession(request: CheckSessionRequest): Promise<CheckSessionResponse> {
        return this.withContext(this.decodeStorageState(request.storageState), async (_context, page) => {
            await this.open(page, this.url(this.selectors.urls.session));
            await this.requireLoggedIn(page);

            return {status: 'ok'};
        });
    }

    async sendReply(request: SendReplyRequest): Promise<SendReplyResponse> {
        return this.withContext(this.decodeStorageState(request.storageState), async (_context, page) => {
            await this.open(page, request.vacancyUrl);
            await this.requireLoggedIn(page);
            if (await this.isVisibleNow(page, this.selectors.reply.alreadyApplied)) {
                return {status: 'duplicate'};
            }

            await this.click(page, this.selectors.reply.replyButton, 'кнопка «Откликнуться»');
            if (request.hhResumeId !== null) {
                await this.click(page, this.selectors.reply.resumeOption.replace('{id}', request.hhResumeId), 'выбор резюме');
            }
            if (await this.isVisibleNow(page, this.selectors.reply.letterToggle)) {
                await this.click(page, this.selectors.reply.letterToggle, 'показ поля письма');
            }
            await this.fill(page, this.selectors.reply.letterInput, request.letterText, 'ввод письма');
            await this.click(page, this.selectors.reply.submitButton, 'отправка отклика');
            const outcome = await this.firstVisible(page, {
                success: this.selectors.reply.success,
                limit: this.selectors.reply.limit,
                captcha: this.selectors.captcha,
            });
            if (outcome === 'captcha') {
                throw new CaptchaDetectedError();
            }
            if (outcome === 'limit') {
                return {status: 'limit'};
            }
            if (outcome === null) {
                throw new StepFailedError('подтверждение отклика', 'не появились ни подтверждение, ни сообщение о пределе');
            }
            const negotiationId = await this.readNegotiationId(page);

            return negotiationId === null ? {status: 'sent'} : {status: 'sent', negotiationId};
        });
    }

    async fetchNegotiationMessages(request: NegotiationMessagesRequest): Promise<NegotiationMessagesResponse> {
        return this.withContext(this.decodeStorageState(request.storageState), async (_context, page) => {
            await this.open(page, this.url(this.selectors.urls.negotiation.replace('{id}', encodeURIComponent(request.hhNegotiationId))));
            await this.requireLoggedIn(page);

            const negotiation = this.selectors.negotiation;
            const messages: NegotiationMessage[] = [];
            for (const row of await page.locator(negotiation.messageRow).all()) {
                const id = await row.getAttribute(negotiation.idAttribute);
                const senderValue = await row.getAttribute(negotiation.senderAttribute);
                const receivedAt = await row.getAttribute(negotiation.timeAttribute);
                const text = (await row.locator(negotiation.text).first().innerText()).trim();
                const sender: MessageSender | undefined = senderValue === null ? undefined : negotiation.senderMap[senderValue];
                if (id === null || sender === undefined || receivedAt === null || text === '') {
                    // Строка без номера, автора или времени — не сообщение (разделитель дат и т. п.); пропускаем её.
                    continue;
                }
                messages.push({id, from: sender, text, receivedAt});
            }

            return {status: 'ok', messages};
        });
    }

    async fetchResumes(request: ResumesRequest): Promise<ResumesResponse> {
        return this.withContext(this.decodeStorageState(request.storageState), async (_context, page) => {
            await this.open(page, this.url(this.selectors.urls.resumes));
            await this.requireLoggedIn(page);

            const resumeSelectors = this.selectors.resumes;
            const resumes: ResumeInfo[] = [];
            for (const card of await page.locator(resumeSelectors.card).all()) {
                const href = await card.locator(resumeSelectors.link).first().getAttribute('href');
                const hhResumeId = href === null ? undefined : new RegExp(resumeSelectors.idPattern).exec(href)?.[1];
                const title = (await card.locator(resumeSelectors.title).first().innerText()).trim();
                if (hhResumeId !== undefined && title !== '') {
                    // Текст резюме на странице списка не показан: он лежит на странице самого резюме и пока не читается.
                    resumes.push({hhResumeId, title, text: ''});
                }
            }

            return {status: 'ok', resumes};
        });
    }

    /** Закрывает общий браузер при остановке процесса. */
    async close(): Promise<void> {
        await this.browser?.close();
        this.browser = null;
    }

    /** Создаёт окружение из данных входа, выполняет сценарий и закрывает окружение, что бы ни случилось. */
    private async withContext<T>(storageState: object | undefined, scenario: (context: BrowserContext, page: Page) => Promise<T>): Promise<T> {
        const browser = await this.ensureBrowser();
        const context = await browser.newContext({
            locale: BROWSER_LOCALE,
            timezoneId: BROWSER_TIMEZONE,
            viewport: VIEWPORT,
            userAgent: USER_AGENT,
            ...(storageState === undefined ? {} : {storageState: storageState as never}),
        });
        try {
            // Снимаем признак автоматизации, по которому сайты узнают управляемый браузер.
            await context.addInitScript(() => {
                Object.defineProperty(navigator, 'webdriver', {get: () => undefined});
            });
            const page = await context.newPage();
            page.setDefaultTimeout(ELEMENT_TIMEOUT_MS);
            page.setDefaultNavigationTimeout(REQUEST_TIMEOUT_MS);

            return await scenario(context, page);
        } finally {
            await context.close();
        }
    }

    private async ensureBrowser(): Promise<Browser> {
        if (this.browser === null || !this.browser.isConnected()) {
            try {
                this.browser = await chromium.launch({headless: true, args: ['--disable-blink-features=AutomationControlled']});
            } catch (failure) {
                throw new StepFailedError('запуск браузера', `Chromium не запустился (установлен ли он: npx playwright install chromium): ${failure instanceof Error ? failure.message : 'неизвестная причина'}`);
            }
        }

        return this.browser;
    }

    private url(pathOrUrl: string): string {
        return new URL(pathOrUrl, hhBaseUrl()).toString();
    }

    private async open(page: Page, url: string): Promise<void> {
        try {
            await page.goto(url, {waitUntil: 'domcontentloaded'});
        } catch (failure) {
            throw new StepFailedError('открытие страницы', failure instanceof Error ? failure.message : 'не открылась');
        }
        await this.pause(page);
        await this.rejectCaptcha(page);
    }

    private async click(page: Page, selector: string, step: string): Promise<void> {
        try {
            await page.locator(selector).first().click({timeout: ELEMENT_TIMEOUT_MS});
        } catch {
            throw new StepFailedError(step, `элемент ${selector} не найден или недоступен`);
        }
        await this.pause(page);
    }

    private async fill(page: Page, selector: string, value: string, step: string): Promise<void> {
        try {
            await page.locator(selector).first().fill(value, {timeout: ELEMENT_TIMEOUT_MS});
        } catch {
            throw new StepFailedError(step, `поле ${selector} не найдено или недоступно`);
        }
        await this.pause(page);
    }

    /** Ждёт, пока в странице появится любой из элементов; возвращает ключ первого появившегося, null — не появился ни один. */
    private async firstVisible<K extends string>(page: Page, candidates: Record<K, string>): Promise<K | null> {
        const waits = (Object.entries(candidates) as Array<[K, string]>).map(async ([key, selector]) => {
            await page.locator(selector).first().waitFor({state: 'visible', timeout: ELEMENT_TIMEOUT_MS});

            return key;
        });
        try {
            return await Promise.any(waits);
        } catch {
            return null;
        }
    }

    /** Виден ли элемент прямо сейчас, без ожидания: для «необязательных» элементов, когда страница уже устоялась. */
    private async isVisibleNow(page: Page, selector: string): Promise<boolean> {
        return page.locator(selector).first().isVisible();
    }

    /** Появится ли элемент за указанное время. */
    private async appearsWithin(page: Page, selector: string, timeoutMs: number): Promise<boolean> {
        try {
            await page.locator(selector).first().waitFor({state: 'visible', timeout: timeoutMs});

            return true;
        } catch {
            return false;
        }
    }

    private async rejectCaptcha(page: Page): Promise<void> {
        if (await this.isVisibleNow(page, this.selectors.captcha)) {
            throw new CaptchaDetectedError();
        }
    }

    private async requireLoggedIn(page: Page): Promise<void> {
        if (!(await this.appearsWithin(page, this.selectors.loggedIn, LOGGED_IN_TIMEOUT_MS))) {
            throw new AuthExpiredError();
        }
    }

    /**
     * Первый шаг формы входа hh.ru: выбор «Я ищу работу» и переход дальше. Если шага нет (вход уже на втором шаге), ничего не делает.
     */
    private async passAccountTypeStep(page: Page): Promise<void> {
        if (await this.isVisibleNow(page, this.selectors.login.accountTypeStep)) {
            await this.click(page, this.selectors.login.accountTypeApplicant, 'выбор типа аккаунта');
            await this.click(page, this.selectors.login.accountTypeContinue, 'переход к вводу контакта');
        }
    }

    /**
     * Значение для поля контакта: у телефона поле принимает национальный номер без кода страны, у почты значение как есть.
     */
    private contactFieldValue(contactType: 'phone' | 'email', contactValue: string): string {
        if (contactType === 'email') {
            return contactValue;
        }
        const digits = contactValue.replace(/\D/g, '');

        return digits.length === 11 && (digits.startsWith('7') || digits.startsWith('8')) ? digits.slice(1) : digits;
    }

    private async chooseContactType(page: Page, contactType: 'phone' | 'email'): Promise<void> {
        const tab = contactType === 'phone' ? this.selectors.login.phoneTab : this.selectors.login.emailTab;
        if (await this.isVisibleNow(page, tab)) {
            await this.click(page, tab, 'выбор способа входа');
        }
    }

    private async pause(page: Page): Promise<void> {
        await page.waitForTimeout(HUMAN_PAUSE_MIN_MS + Math.floor(Math.random() * (HUMAN_PAUSE_MAX_MS - HUMAN_PAUSE_MIN_MS + 1)));
    }

    /** Номер переписки из ссылки на неё: отклик мог уйти и без неё, тогда номера нет. */
    private async readNegotiationId(page: Page): Promise<string | null> {
        const href = await page.locator(this.selectors.reply.negotiationLink).first().getAttribute('href', {timeout: ELEMENT_TIMEOUT_MS}).catch(() => null);
        const match = href === null ? null : new RegExp(this.selectors.reply.negotiationIdPattern).exec(href);

        return match?.[1] ?? null;
    }

    private decodeStorageState(storageState: string): object {
        try {
            const parsed: unknown = JSON.parse(storageState);
            if (typeof parsed === 'object' && parsed !== null) {
                return parsed;
            }
        } catch {
            // Непригодные данные входа ничем не отличаются от устаревших.
        }
        throw new AuthExpiredError();
    }

    /** Незавершённый вход — это cookies окружения: процесс не хранит состояние, поэтому отдаёт их серверной части. */
    private async encodeLoginState(context: BrowserContext): Promise<string> {
        return Buffer.from(JSON.stringify(await context.storageState())).toString('base64');
    }

    /** Итог успешного входа: данные браузера и срок входа, если он известен. */
    private async connectedResult(context: BrowserContext): Promise<{status: 'connected'; storageState: string; expiresAt?: string}> {
        const storageState = await context.storageState();
        const expiresAt = this.authCookieExpiry(storageState);

        return {status: 'connected', storageState: JSON.stringify(storageState), ...(expiresAt === null ? {} : {expiresAt})};
    }

    private decodeLoginState(loginState: string): object | null {
        try {
            const parsed: unknown = JSON.parse(Buffer.from(loginState, 'base64').toString('utf8'));

            return typeof parsed === 'object' && parsed !== null ? parsed : null;
        } catch {
            return null;
        }
    }

    /** Когда истекает вход: срок cookie авторизации; null — cookie сессионная или её нет. */
    private authCookieExpiry(storageState: {cookies: Array<{name: string; expires: number}>}): string | null {
        const authCookie = storageState.cookies.find((cookie) => cookie.name === this.selectors.authCookie);

        return authCookie !== undefined && authCookie.expires > 0 ? new Date(authCookie.expires * 1000).toISOString() : null;
    }
}
