import { MutationCache, QueryCache, QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { useMemo } from 'react';
import { NavLink, Navigate, Route, Routes } from 'react-router-dom';
import { ApiProvider } from '../api/ApiContext';
import { ApiClient, ApiError } from '../api/client';
import { AgentPage } from '../pages/AgentPage';
import { ConnectPage } from '../pages/ConnectPage';
import { DashboardPage } from '../pages/DashboardPage';
import { RepliesPage } from '../pages/RepliesPage';
import { SettingsPage } from '../pages/SettingsPage';
import { VacanciesPage } from '../pages/VacanciesPage';
import { useAuthStore } from '../stores/authStore';
import { ErrorBoundary } from '../widgets/ErrorBoundary';
import { TokenGate } from './TokenGate';

const NAVIGATION = [
    { to: '/', label: 'Сводка' },
    { to: '/vacancies', label: 'Вакансии' },
    { to: '/replies', label: 'Отклики' },
    { to: '/settings', label: 'Настройки' },
    { to: '/connect', label: 'hh.ru' },
    { to: '/agent', label: 'Помощник' },
];

/** Повторять запрос стоит только при обрыве связи: ошибки API (401, 422) от повтора не пройдут. */
function shouldRetry(failureCount: number, error: unknown): boolean {
    return error instanceof ApiError && error.code === 'network' && failureCount < 2;
}

export function App({ client }: { client?: ApiClient }) {
    const token = useAuthStore((state) => state.token);
    const clearToken = useAuthStore((state) => state.clearToken);
    const apiClient = useMemo(() => client ?? new ApiClient(() => useAuthStore.getState().token), [client]);
    const queryClient = useMemo(
        () => {
            const dropTokenIfRejected = (error: unknown) => error instanceof ApiError && error.status === 401 && clearToken();

            return new QueryClient({
                // Сервер не принял токен: показываем форму ввода заново, а не бесконечные ошибки на каждой странице.
                queryCache: new QueryCache({ onError: dropTokenIfRejected }),
                mutationCache: new MutationCache({ onError: dropTokenIfRejected }),
                defaultOptions: { queries: { retry: shouldRetry, refetchOnWindowFocus: false } },
            });
        },
        [clearToken],
    );

    return (
        <TokenGate>
            <ApiProvider client={apiClient}>
                <QueryClientProvider client={queryClient}>
                    <header>
                        <nav aria-label="Разделы">
                            {NAVIGATION.map((link) => <NavLink key={link.to} to={link.to} end>{link.label}</NavLink>)}
                        </nav>
                        {token !== '' && <button type="button" onClick={clearToken}>Выйти</button>}
                    </header>
                    <main>
                        <ErrorBoundary area="Страница">
                            <Routes>
                                <Route path="/" element={<DashboardPage />} />
                                <Route path="/vacancies" element={<VacanciesPage />} />
                                <Route path="/replies" element={<RepliesPage />} />
                                <Route path="/settings" element={<SettingsPage />} />
                                <Route path="/connect" element={<ConnectPage />} />
                                <Route path="/agent" element={<AgentPage />} />
                                <Route path="*" element={<Navigate to="/" replace />} />
                            </Routes>
                        </ErrorBoundary>
                    </main>
                </QueryClientProvider>
            </ApiProvider>
        </TokenGate>
    );
}
