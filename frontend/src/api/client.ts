import { z } from 'zod';
import { apiErrorBodySchema } from './schemas/common';

/** Ошибка обращения к серверу: код из тела ответа API либо служебный (network, bad_response, http_error). */
export class ApiError extends Error {
    constructor(
        readonly status: number,
        readonly code: string,
        message: string,
    ) {
        super(message);
        this.name = 'ApiError';
    }
}

type HttpMethod = 'GET' | 'POST' | 'PUT' | 'DELETE';

/** Единственное место, где интерфейс обращается к серверу: токен, JSON, разбор ответа по описанию формы. */
export class ApiClient {
    constructor(
        private readonly token: () => string,
        private readonly fetcher: typeof fetch = (input, init) => fetch(input, init),
        private readonly baseUrl: string = '/api/v1',
    ) {}

    get<Schema extends z.ZodTypeAny>(path: string, schema: Schema): Promise<z.infer<Schema>> {
        return this.request('GET', path, schema);
    }

    post<Schema extends z.ZodTypeAny>(path: string, schema: Schema, body: unknown = {}): Promise<z.infer<Schema>> {
        return this.request('POST', path, schema, body);
    }

    put<Schema extends z.ZodTypeAny>(path: string, schema: Schema, body: unknown): Promise<z.infer<Schema>> {
        return this.request('PUT', path, schema, body);
    }

    delete<Schema extends z.ZodTypeAny>(path: string, schema: Schema): Promise<z.infer<Schema>> {
        return this.request('DELETE', path, schema);
    }

    private async request<Schema extends z.ZodTypeAny>(
        method: HttpMethod,
        path: string,
        schema: Schema,
        body?: unknown,
    ): Promise<z.infer<Schema>> {
        const response = await this.fetchOrFail(method, path, body);
        const responseJson: unknown = await response.json().catch(() => null);
        if (!response.ok) {
            throw this.errorFrom(response.status, responseJson);
        }
        const parsed = schema.safeParse(responseJson);
        if (!parsed.success) {
            throw new ApiError(response.status, 'bad_response', 'Сервер ответил в непонятной форме');
        }

        return parsed.data;
    }

    private async fetchOrFail(method: HttpMethod, path: string, body: unknown): Promise<Response> {
        try {
            return await this.fetcher(this.baseUrl + path, {
                method,
                headers: {
                    Authorization: `Bearer ${this.token()}`,
                    Accept: 'application/json',
                    ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
                },
                body: body === undefined ? undefined : JSON.stringify(body),
            });
        } catch {
            throw new ApiError(0, 'network', 'Нет связи с сервером');
        }
    }

    private errorFrom(status: number, responseJson: unknown): ApiError {
        const parsed = apiErrorBodySchema.safeParse(responseJson);
        if (parsed.success) {
            return new ApiError(status, parsed.data.error.code, parsed.data.error.message);
        }

        return new ApiError(status, 'http_error', `Сервер ответил с кодом ${status}`);
    }
}
