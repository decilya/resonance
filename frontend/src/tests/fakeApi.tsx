import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render } from '@testing-library/react';
import type { ReactElement } from 'react';
import { MemoryRouter } from 'react-router-dom';
import { ApiProvider } from '../api/ApiContext';
import { ApiClient } from '../api/client';

export interface FakeReply {
    status?: number;
    body: unknown;
}

type Handler = FakeReply | ((requestBody: unknown) => FakeReply);

/** Подставной сервер: ключ «МЕТОД /путь» (без /api/v1, без параметров запроса) → ответ. Запросы запоминаются. */
export class FakeServer {
    readonly requests: { method: string; path: string; body: unknown }[] = [];

    constructor(private readonly handlers: Record<string, Handler>) {}

    readonly fetcher: typeof fetch = (input, init) => {
        const url = String(input).replace('/api/v1', '');
        const path = url.split('?')[0] ?? url;
        const method = init?.method ?? 'GET';
        const requestBody: unknown = typeof init?.body === 'string' ? JSON.parse(init.body) : undefined;
        this.requests.push({ method, path, body: requestBody });
        const handler = this.handlers[`${method} ${path}`];
        if (handler === undefined) {
            return Promise.resolve(new Response(JSON.stringify({ error: { code: 'not_found', message: 'Нет такого метода' } }), { status: 404 }));
        }
        const reply = typeof handler === 'function' ? handler(requestBody) : handler;

        return Promise.resolve(new Response(JSON.stringify(reply.body), { status: reply.status ?? 200 }));
    };

    client(): ApiClient {
        return new ApiClient(() => 'test-token', this.fetcher);
    }
}

export function renderWithServer(ui: ReactElement, server: FakeServer, route = '/') {
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } });

    return render(
        <MemoryRouter initialEntries={[route]}>
            <ApiProvider client={server.client()}>
                <QueryClientProvider client={queryClient}>{ui}</QueryClientProvider>
            </ApiProvider>
        </MemoryRouter>,
    );
}
