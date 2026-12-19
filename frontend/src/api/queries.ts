import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { z } from 'zod';
import { useApi } from './ApiContext';
import { agentStatusSchema, agentSwitchSchema } from './schemas/agent';
import { statusSchema } from './schemas/common';
import { chartSchema, filterStatsSchema, statsSchema } from './schemas/dashboard';
import { connectResultSchema, hhStatusSchema, type ContactType } from './schemas/hh';
import { messagesSchema, replyPageSchema, type ReplyTab } from './schemas/replies';
import {
    filterSettingsSchema,
    letterSettingsSchema,
    pacingSettingsSchema,
    providersSchema,
    resumesSchema,
    searchQueriesSchema,
    searchQuerySchema,
    resumeSavedSchema,
    type FilterSettings,
    type LetterSettings,
    type PacingSettings,
} from './schemas/settings';
import { codeWordSchema, testLetterSchema, vacancyPageSchema, type VacancyFilter } from './schemas/vacancies';

/** Как часто обновляются живые данные, миллисекунд (сводка и состояние помощника). */
const LIVE_REFETCH_MS = 15_000;

export interface ContactCredentials {
    contactType: ContactType;
    contactValue: string;
    acceptRisk: boolean;
}

export function useAgentStatus() {
    const api = useApi();
    return useQuery({ queryKey: ['agent', 'status'], queryFn: () => api.get('/agent/status', agentStatusSchema), refetchInterval: LIVE_REFETCH_MS });
}

export function useAgentSwitch() {
    const api = useApi();
    const queryClient = useQueryClient();
    return useMutation({
        mutationFn: (action: 'start' | 'stop') => api.post(`/agent/${action}`, agentSwitchSchema),
        onSuccess: () => queryClient.invalidateQueries({ queryKey: ['agent'] }),
    });
}

export function useDashboard(days: number) {
    const api = useApi();
    const stats = useQuery({ queryKey: ['dashboard', 'stats'], queryFn: () => api.get('/dashboard/stats', statsSchema), refetchInterval: LIVE_REFETCH_MS });
    const chart = useQuery({ queryKey: ['dashboard', 'chart', days], queryFn: () => api.get(`/dashboard/chart?days=${days}`, chartSchema) });
    const filterStats = useQuery({
        queryKey: ['dashboard', 'filter-stats', days],
        queryFn: () => api.get(`/dashboard/filter-stats?days=${days}`, filterStatsSchema),
    });
    return { stats, chart, filterStats };
}

export function useHhStatus() {
    const api = useApi();
    return useQuery({ queryKey: ['hh', 'status'], queryFn: () => api.get('/hh/status', hhStatusSchema) });
}

export function useConnectHh() {
    const api = useApi();
    const queryClient = useQueryClient();
    const refreshStatus = () => queryClient.invalidateQueries({ queryKey: ['hh'] });
    return {
        requestCode: useMutation({
            mutationFn: (credentials: ContactCredentials) => api.post('/hh/connect/start', connectResultSchema, credentials),
        }),
        verifyCode: useMutation({
            mutationFn: (code: string) => api.post('/hh/connect/verify', connectResultSchema, { code }),
            onSuccess: refreshStatus,
        }),
        loginWithPassword: useMutation({
            mutationFn: (credentials: ContactCredentials & { password: string }) => api.post('/hh/connect/password', connectResultSchema, credentials),
            onSuccess: refreshStatus,
        }),
        importSession: useMutation({
            mutationFn: (input: { storageStateJson: string; acceptRisk: boolean }) => api.post('/hh/connect/import', connectResultSchema, input),
            onSuccess: refreshStatus,
        }),
        disconnect: useMutation({
            mutationFn: () => api.post('/hh/disconnect', statusSchema),
            onSuccess: refreshStatus,
        }),
    };
}

export function useVacancies(filter: VacancyFilter, page: number) {
    const api = useApi();
    return useQuery({
        queryKey: ['vacancies', filter, page],
        queryFn: () => api.get(`/vacancies?filter=${filter}&page=${page}`, vacancyPageSchema),
    });
}

export function useUpdateCodeWord() {
    const api = useApi();
    const queryClient = useQueryClient();
    return useMutation({
        mutationFn: (input: { vacancyId: string; codeWord: string | null }) =>
            api.put(`/vacancies/${input.vacancyId}/code-word`, codeWordSchema, { codeWord: input.codeWord }),
        onSuccess: () => queryClient.invalidateQueries({ queryKey: ['vacancies'] }),
    });
}

export function useTestLetter() {
    const api = useApi();
    return useMutation({ mutationFn: (vacancyId: string) => api.post('/llm/test-letter', testLetterSchema, { vacancyId }) });
}

export function useReplies(tab: ReplyTab, page: number) {
    const api = useApi();
    return useQuery({ queryKey: ['replies', tab, page], queryFn: () => api.get(`/replies?tab=${tab}&page=${page}`, replyPageSchema) });
}

export function useReplyMessages(replyId: string | null) {
    const api = useApi();
    return useQuery({
        queryKey: ['replies', 'messages', replyId],
        queryFn: () => api.get(`/replies/${replyId}/messages`, messagesSchema),
        enabled: replyId !== null,
    });
}

export function useReplyActions() {
    const api = useApi();
    const queryClient = useQueryClient();
    const refreshReplies = () => queryClient.invalidateQueries({ queryKey: ['replies'] });
    return {
        retry: useMutation({ mutationFn: (replyId: string) => api.post(`/replies/${replyId}/retry`, statusSchema), onSuccess: refreshReplies }),
        markBadLetter: useMutation({ mutationFn: (replyId: string) => api.post(`/replies/${replyId}/mark-bad-letter`, statusSchema) }),
    };
}

export function useFilterSettings() {
    const api = useApi();
    const queryClient = useQueryClient();
    return {
        query: useQuery({ queryKey: ['settings', 'filter'], queryFn: () => api.get('/settings', filterSettingsSchema) }),
        save: useMutation({
            mutationFn: (settings: Omit<FilterSettings, 'minSalaryCurrency'>) => api.put('/settings', filterSettingsSchema, settings),
            onSuccess: () => queryClient.invalidateQueries({ queryKey: ['settings', 'filter'] }),
        }),
    };
}

export function useLetterSettings() {
    const api = useApi();
    const queryClient = useQueryClient();
    return {
        query: useQuery({ queryKey: ['settings', 'letter'], queryFn: () => api.get('/settings/letter', letterSettingsSchema) }),
        save: useMutation({
            mutationFn: (settings: Omit<LetterSettings, 'defaultSystemPrompt'>) => api.put('/settings/letter', letterSettingsSchema, settings),
            onSuccess: () => queryClient.invalidateQueries({ queryKey: ['settings', 'letter'] }),
        }),
    };
}

export function usePacingSettings() {
    const api = useApi();
    const queryClient = useQueryClient();
    return {
        query: useQuery({ queryKey: ['settings', 'pacing'], queryFn: () => api.get('/settings/pacing', pacingSettingsSchema) }),
        save: useMutation({
            mutationFn: (settings: PacingSettings) => api.put('/settings/pacing', pacingSettingsSchema, settings),
            onSuccess: () => queryClient.invalidateQueries({ queryKey: ['settings', 'pacing'] }),
        }),
    };
}

export function useSearchQueries() {
    const api = useApi();
    const queryClient = useQueryClient();
    const refresh = () => queryClient.invalidateQueries({ queryKey: ['search-queries'] });
    return {
        query: useQuery({ queryKey: ['search-queries'], queryFn: () => api.get('/search-queries', searchQueriesSchema) }),
        add: useMutation({ mutationFn: (queryText: string) => api.post('/search-queries', searchQuerySchema, { queryText }), onSuccess: refresh }),
        remove: useMutation({ mutationFn: (id: string) => api.delete(`/search-queries/${id}`, statusSchema), onSuccess: refresh }),
    };
}

export function useResumes() {
    const api = useApi();
    const queryClient = useQueryClient();
    const refresh = () => queryClient.invalidateQueries({ queryKey: ['resumes'] });
    return {
        query: useQuery({ queryKey: ['resumes'], queryFn: () => api.get('/resumes', resumesSchema) }),
        sync: useMutation({ mutationFn: () => api.post('/resumes/sync', z.object({ status: z.string(), count: z.number().int() })), onSuccess: refresh }),
        save: useMutation({
            mutationFn: (resume: { id: string; title: string; text: string; isActive: boolean }) => api.put(`/resumes/${resume.id}`, resumeSavedSchema, resume),
            onSuccess: refresh,
        }),
    };
}

export function useLlmProviders() {
    const api = useApi();
    return useQuery({ queryKey: ['llm', 'providers'], queryFn: () => api.get('/llm/providers', providersSchema) });
}
