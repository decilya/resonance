import { describe, expect, it } from 'vitest';
import { z } from 'zod';
import { ApiClient, ApiError } from './client';

const schema = z.object({ ok: z.boolean() });

function clientReturning(response: Response | Error, seen: { headers?: HeadersInit } = {}): ApiClient {
    const fetcher: typeof fetch = (_input, init) => {
        seen.headers = init?.headers;
        return response instanceof Error ? Promise.reject(response) : Promise.resolve(response);
    };

    return new ApiClient(() => 'secret', fetcher);
}

describe('ApiClient', () => {
    it('шлёт токен и разбирает ответ по схеме', async () => {
        const seen: { headers?: HeadersInit } = {};
        const result = await clientReturning(new Response('{"ok":true}'), seen).get('/x', schema);

        expect(result).toEqual({ ok: true });
        expect(seen.headers).toMatchObject({ Authorization: 'Bearer secret' });
    });

    it('ошибка API несёт код и сообщение из тела', async () => {
        const response = new Response('{"error":{"code":"consent_required","message":"Нужно согласие"}}', { status: 422 });

        await expect(clientReturning(response).post('/x', schema)).rejects.toMatchObject({ status: 422, code: 'consent_required', message: 'Нужно согласие' });
    });

    it('ответ без тела ошибки — общая ошибка с кодом статуса', async () => {
        await expect(clientReturning(new Response('oops', { status: 502 })).get('/x', schema)).rejects.toMatchObject({ code: 'http_error', status: 502 });
    });

    it('ответ не по схеме — bad_response', async () => {
        await expect(clientReturning(new Response('{"ok":"yes"}')).get('/x', schema)).rejects.toMatchObject({ code: 'bad_response' });
    });

    it('обрыв связи — network', async () => {
        const failure = clientReturning(new TypeError('failed to fetch')).get('/x', schema);

        await expect(failure).rejects.toBeInstanceOf(ApiError);
        await expect(failure).rejects.toMatchObject({ code: 'network' });
    });
});
