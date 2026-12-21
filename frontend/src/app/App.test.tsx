import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it } from 'vitest';
import { useAuthStore } from '../stores/authStore';
import { FakeServer } from '../tests/fakeApi';
import { App } from './App';

const unauthorized = { status: 401, body: { error: { code: 'unauthorized', message: 'Неверный токен' } } };

function renderApp(server: FakeServer, route = '/') {
    return render(
        <MemoryRouter initialEntries={[route]}>
            <App client={server.client()} />
        </MemoryRouter>,
    );
}

describe('App', () => {
    beforeEach(() => useAuthStore.setState({ token: 'abc' }));

    it('показывает навигацию и страницу по адресу', async () => {
        const server = new FakeServer({ 'GET /agent/status': runningAgentStatus() });
        renderApp(server, '/agent');

        expect(screen.getByRole('navigation', { name: 'Разделы' })).toBeInTheDocument();
        expect(await screen.findByRole('heading', { name: 'Помощник' })).toBeInTheDocument();
    });

    it('неизвестный адрес ведёт на сводку', async () => {
        renderApp(new FakeServer({}), '/nowhere');

        expect(await screen.findByRole('heading', { name: 'Сводка' })).toBeInTheDocument();
    });

    it('токен, который сервер не принял, сбрасывается и снова просится форма ввода', async () => {
        renderApp(new FakeServer({ 'GET /dashboard/stats': unauthorized, 'GET /dashboard/chart': unauthorized, 'GET /dashboard/filter-stats': unauthorized }));

        expect(await screen.findByLabelText('Токен доступа к API')).toBeInTheDocument();
        expect(useAuthStore.getState().token).toBe('');
    });

    it('токен, отвергнутый при действии (не только при чтении), тоже сбрасывается', async () => {
        const server = new FakeServer({ 'GET /agent/status': runningAgentStatus(), 'POST /agent/stop': unauthorized });
        renderApp(server, '/agent');

        await userEvent.click(await screen.findByRole('button', { name: 'Остановить помощника' }));

        expect(await screen.findByLabelText('Токен доступа к API')).toBeInTheDocument();
        expect(useAuthStore.getState().token).toBe('');
    });

    it('«Выйти» убирает токен', async () => {
        renderApp(new FakeServer({}));

        await userEvent.click(screen.getByRole('button', { name: 'Выйти' }));

        expect(useAuthStore.getState().token).toBe('');
    });
});

function runningAgentStatus() {
    return { body: { running: true, lastCycleAt: null, sentToday: 0, consumerLags: [], deadLetters: [], heartbeats: [], outboxBacklog: 0, parkedOutboxEvents: 0, sendingPaused: false, sendingPauseReason: null, alerts: [] } };
}
