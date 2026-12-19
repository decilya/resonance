import type { UseQueryResult } from '@tanstack/react-query';
import type { ReactNode } from 'react';
import { ApiError } from '../api/client';

export function errorText(error: unknown): string {
    return error instanceof ApiError ? error.message : 'Что-то пошло не так';
}

/** Показывает загрузку или ошибку запроса, а при готовых данных — содержимое. */
export function QueryState<Data>({ query, children }: { query: UseQueryResult<Data>; children: (data: Data) => ReactNode }) {
    if (query.isPending) {
        return <p aria-busy="true">Загрузка…</p>;
    }
    if (query.isError) {
        return (
            <p role="alert" className="error">
                {errorText(query.error)}
            </p>
        );
    }

    return <>{children(query.data)}</>;
}

/** Сообщение об ошибке последнего действия (изменения), если оно было. */
export function MutationError({ error }: { error: unknown }) {
    return error === null || error === undefined ? null : (
        <p role="alert" className="error">
            {errorText(error)}
        </p>
    );
}
