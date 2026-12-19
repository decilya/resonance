import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { ErrorBoundary } from '../widgets/ErrorBoundary';
import { FakeServer, renderWithServer } from '../tests/fakeApi';
import { render } from '@testing-library/react';
import { AgentPage } from './AgentPage';
import { ConnectPage } from './ConnectPage';
import { DashboardPage } from './DashboardPage';
import { RepliesPage } from './RepliesPage';
import { SettingsPage } from './SettingsPage';
import { VacanciesPage } from './VacanciesPage';

const agentStatus = {
    running: false,
    lastCycleAt: null,
    sentToday: 3,
    consumerLags: [{ group: 'letter-writer', lag: 2 }],
    deadLetters: [{ topic: 'dlq.reply.send', count: 1 }],
    heartbeats: [{ processName: 'scheduler', lastBeatAt: '2026-12-20T10:00:00+00:00', stale: false }],
    outboxBacklog: 0,
    parkedOutboxEvents: 0,
    sendingPaused: false,
    sendingPauseReason: null,
    alerts: ['Очередь необработанных не пуста'],
};

describe('AgentPage', () => {
    it('показывает состояние и включает помощника', async () => {
        const server = new FakeServer({
            'GET /agent/status': { body: agentStatus },
            'POST /agent/start': { body: { running: true, wasAlreadyRunning: false } },
        });
        renderWithServer(<AgentPage />, server);

        expect(await screen.findByText('остановлен')).toBeInTheDocument();
        expect(screen.getByRole('alert')).toHaveTextContent('Очередь необработанных не пуста');
        await userEvent.click(screen.getByRole('button', { name: 'Запустить помощника' }));

        await waitFor(() => expect(server.requests.some((request) => request.path === '/agent/start')).toBe(true));
    });

    it('ошибка API показывается текстом', async () => {
        const server = new FakeServer({ 'GET /agent/status': { status: 401, body: { error: { code: 'unauthorized', message: 'Неверный токен' } } } });
        renderWithServer(<AgentPage />, server);

        expect(await screen.findByRole('alert')).toHaveTextContent('Неверный токен');
    });
});

describe('DashboardPage', () => {
    it('показывает цифры, график и причины отсева', async () => {
        const server = new FakeServer({
            'GET /dashboard/stats': { body: { sentToday: 7, rejectedByRulesToday: 4, rejectedByModelToday: 1, invitationsToday: 1, sentLast24Hours: 7, remainingToLimit: 13, totalSent: 40, totalInvitations: 2, invitationRatePercent: 5 } },
            'GET /dashboard/chart': { body: { points: [{ date: '2026-12-19', sent: 5, invitations: 1 }, { date: '2026-12-20', sent: 7, invitations: 0 }] } },
            'GET /dashboard/filter-stats': { body: { entries: [{ reason: 'Зарплата ниже порога', count: 4 }], totalRejected: 4 } },
        });
        renderWithServer(<DashboardPage />, server);

        expect(await screen.findByText('13')).toBeInTheDocument();
        expect(screen.getByText('5.0%')).toBeInTheDocument();
        expect(screen.getByRole('list', { name: 'Отклики по дням' }).children).toHaveLength(2);
        expect(await screen.findByText(/Зарплата ниже порога: 4/)).toBeInTheDocument();
    });
});

describe('ConnectPage', () => {
    const notConnected = { body: { connected: false, contactType: null, connectionMethod: null, expiresAt: null } };

    it('вход по коду: запрос кода, затем поле кода и подтверждение', async () => {
        const server = new FakeServer({
            'GET /hh/status': notConnected,
            'POST /hh/connect/start': { body: { status: 'code_sent' } },
            'POST /hh/connect/verify': { body: { status: 'connected', expiresAt: null } },
        });
        renderWithServer(<ConnectPage />, server);

        await userEvent.type(await screen.findByLabelText('Номер телефона'), '9001234567');
        await userEvent.click(screen.getByLabelText(/Понимаю/));
        await userEvent.click(screen.getByRole('button', { name: 'Получить код' }));
        await userEvent.type(await screen.findByLabelText('Код из сообщения'), '123456');
        await userEvent.click(screen.getByRole('button', { name: 'Подтвердить код' }));

        await waitFor(() => expect(server.requests.filter((request) => request.path === '/hh/connect/verify')).toHaveLength(1));
        expect(server.requests.find((request) => request.path === '/hh/connect/start')?.body).toEqual({ contactType: 'phone', contactValue: '9001234567', acceptRisk: true });
        expect(server.requests.find((request) => request.path === '/hh/connect/verify')?.body).toEqual({ code: '123456' });
    });

    it('без согласия сервер отвечает ошибкой, она видна', async () => {
        const server = new FakeServer({
            'GET /hh/status': notConnected,
            'POST /hh/connect/password': { status: 422, body: { error: { code: 'consent_required', message: 'Нужно согласие' } } },
        });
        renderWithServer(<ConnectPage />, server);

        await userEvent.click(await screen.findByLabelText('По логину и паролю'));
        await userEvent.type(screen.getByLabelText('Номер телефона'), '9001234567');
        await userEvent.type(screen.getByLabelText('Пароль'), 'pw');
        await userEvent.click(screen.getByRole('button', { name: 'Войти' }));

        expect(await screen.findByText('Нужно согласие')).toBeInTheDocument();
    });

    it('подключённый hh.ru можно отключить', async () => {
        const server = new FakeServer({
            'GET /hh/status': { body: { connected: true, contactType: 'phone', connectionMethod: 'code', expiresAt: '2027-01-01T00:00:00+00:00' } },
            'POST /hh/disconnect': { body: { status: 'disconnected' } },
        });
        renderWithServer(<ConnectPage />, server);

        await userEvent.click(await screen.findByRole('button', { name: 'Отключить' }));

        await waitFor(() => expect(server.requests.some((request) => request.path === '/hh/disconnect')).toBe(true));
    });
});

const vacancy = {
    id: 'v-1', hhVacancyId: '1', title: 'PHP-разработчик', companyName: 'Рога', salaryFrom: 200000, salaryTo: null, currency: 'RUR', city: 'Москва',
    url: 'https://hh.ru/vacancy/1', codeWord: null, publishedAt: '2026-12-19T10:00:00+00:00',
    evaluation: { state: 'rejected', reason: 'Стоп-слово: 1С', aiScore: null },
};
const page = { page: 1, perPage: 20, total: 1, totalPages: 1 };

describe('VacanciesPage', () => {
    it('показывает вакансии, причину отсева и пробное письмо', async () => {
        const server = new FakeServer({
            'GET /vacancies': { body: { items: [vacancy], ...page } },
            'POST /llm/test-letter': { body: { letterText: 'Здравствуйте!', provider: 'ollama', tokensUsed: 10, violations: [], valid: true } },
        });
        renderWithServer(<VacanciesPage />, server);

        expect(await screen.findByText('PHP-разработчик')).toBeInTheDocument();
        expect(screen.getByText(/Стоп-слово: 1С/)).toBeInTheDocument();
        await userEvent.click(screen.getByRole('button', { name: 'Проверить письмо' }));

        expect(await screen.findByLabelText('Пробное письмо')).toHaveTextContent('Здравствуйте!');
    });

    it('смена фильтра запрашивает нужный список', async () => {
        const server = new FakeServer({ 'GET /vacancies': { body: { items: [], ...page, total: 0 } } });
        renderWithServer(<VacanciesPage />, server);

        await userEvent.click(await screen.findByRole('button', { name: 'Отсеяны' }));

        expect(await screen.findByText('Вакансий нет.')).toBeInTheDocument();
    });
});

describe('RepliesPage', () => {
    const reply = (status: string) => ({ id: 'r-1', vacancyTitle: 'Go-разработчик', companyName: 'Компания', salaryFrom: null, salaryTo: null, status, sentAt: null });

    it('кнопка «Повторить» есть только у отклика с ошибкой', async () => {
        const server = new FakeServer({
            'GET /replies': { body: { items: [reply('error')], ...page } },
            'POST /replies/r-1/retry': { body: { status: 'requeued' } },
        });
        renderWithServer(<RepliesPage />, server);

        await userEvent.click(await screen.findByRole('button', { name: 'Повторить' }));

        await waitFor(() => expect(server.requests.some((request) => request.path === '/replies/r-1/retry')).toBe(true));
    });

    it('у отправленного отклика повтора нет, переписка раскрывается', async () => {
        const server = new FakeServer({
            'GET /replies': { body: { items: [reply('sent')], ...page } },
            'GET /replies/r-1/messages': { body: { messages: [{ id: 'm1', fromType: 'employer', text: 'Приглашаем на интервью', messageType: 'invitation', receivedAt: '2026-12-20T09:00:00+00:00' }] } },
        });
        renderWithServer(<RepliesPage />, server);

        await userEvent.click(await screen.findByRole('button', { name: 'Показать переписку' }));

        expect(screen.queryByRole('button', { name: 'Повторить' })).not.toBeInTheDocument();
        expect(await screen.findByText('Приглашаем на интервью')).toBeInTheDocument();
    });
});

describe('SettingsPage', () => {
    it('добавляет поисковую фразу', async () => {
        const server = new FakeServer({
            'GET /search-queries': { body: { items: [{ id: 'q-1', queryText: 'php' }] } },
            'POST /search-queries': { status: 201, body: { id: 'q-2', queryText: 'symfony' } },
            'GET /resumes': { body: { items: [] } },
            'GET /settings': { body: { minSalary: null, minSalaryCurrency: 'RUR', allowUnspecifiedSalary: true, cities: [], workFormats: [], employmentTypes: [], stopWords: [], excludedCompanies: [], aiFilterEnabled: false, aiFilterPrompt: '' } },
            'GET /settings/letter': { body: { systemPrompt: 'p', aiInstructions: '', tone: 'friendly', contacts: '', llmModel: 'm', defaultSystemPrompt: 'p' } },
            'GET /settings/pacing': { body: { minGapSeconds: 60, maxGapSeconds: 180, nightPauseEnabled: true } },
            'GET /llm/providers': { body: { items: [{ name: 'ollama', isPaid: false, circuitOpen: true }] } },
        });
        renderWithServer(<SettingsPage />, server);

        expect(await screen.findByText('php')).toBeInTheDocument();
        expect(await screen.findByText(/временно отключена/)).toBeInTheDocument();
        await userEvent.type(screen.getByLabelText('Новая фраза'), 'symfony');
        await userEvent.click(screen.getByRole('button', { name: 'Добавить' }));

        await waitFor(() => expect(server.requests.find((request) => request.path === '/search-queries' && request.method === 'POST')?.body).toEqual({ queryText: 'symfony' }));
    });

    it('сохраняет темп откликов с числами', async () => {
        const server = new FakeServer({
            'GET /search-queries': { body: { items: [] } },
            'GET /resumes': { body: { items: [] } },
            'GET /settings': { body: { minSalary: null, minSalaryCurrency: 'RUR', allowUnspecifiedSalary: true, cities: [], workFormats: [], employmentTypes: [], stopWords: [], excludedCompanies: [], aiFilterEnabled: false, aiFilterPrompt: '' } },
            'GET /settings/letter': { body: { systemPrompt: 'p', aiInstructions: '', tone: 'friendly', contacts: '', llmModel: 'm', defaultSystemPrompt: 'p' } },
            'GET /settings/pacing': { body: { minGapSeconds: 60, maxGapSeconds: 180, nightPauseEnabled: true } },
            'PUT /settings/pacing': { body: { minGapSeconds: 90, maxGapSeconds: 180, nightPauseEnabled: true } },
            'GET /llm/providers': { body: { items: [] } },
        });
        renderWithServer(<SettingsPage />, server);

        const minGap = await screen.findByLabelText('Пауза между откликами от, секунд');
        await userEvent.clear(minGap);
        await userEvent.type(minGap, '90');
        await userEvent.click(screen.getByRole('button', { name: 'Сохранить темп' }));

        await waitFor(() => expect(server.requests.find((request) => request.method === 'PUT')?.body).toEqual({ minGapSeconds: 90, maxGapSeconds: 180, nightPauseEnabled: true }));
    });
});

describe('ErrorBoundary', () => {
    it('сломанный блок заменяется сообщением, остальное живо', () => {
        const Broken = () => {
            throw new Error('boom');
        };
        const quiet = console.error;
        console.error = () => undefined;
        render(
            <>
                <ErrorBoundary area="Блок"><Broken /></ErrorBoundary>
                <p>Соседний блок</p>
            </>,
        );
        console.error = quiet;

        expect(screen.getByRole('alert')).toHaveTextContent('Не удалось показать «Блок»');
        expect(screen.getByText('Соседний блок')).toBeInTheDocument();
    });
});
