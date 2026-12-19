import {request, type APIRequestContext} from 'playwright';
import {BROWSER_LOCALE, USER_AGENT, chatikBaseUrl} from '../config.js';
import type {MessageSender, NegotiationMessage, NegotiationMessagesResponse} from '../domain.js';
import {AuthExpiredError, StepFailedError} from '../errors.js';

/** Сколько страниц списка чатов просматриваем в поисках нужного: отклики, за которыми следим, свежие, а чатов у соискателя сотни. */
const MAX_CHAT_LIST_PAGES = 5;

/** Адреса JSON-методов чата hh.ru (сверено 2026-12-18 в браузере владельца). */
const CHAT_LIST_PATH = '/chatik/api/chats';
const CHAT_DATA_PATH = '/chatik/api/chat_data';

type ChatLocation = {found: true; chatId: string; topicId: string} | {found: false};

/**
 * Читает переписку по отклику через JSON-методы чата hh.ru (chatik.hh.ru) под cookies сессии: страница чата живёт
 * в iframe чужого происхождения, поэтому разметка недоступна, а сам чат получает сообщения теми же запросами.
 * Браузер не нужен: запросы идут с cookies из данных входа.
 */
export class HhChatReader {
    /**
     * Читает сообщения переписки.
     *
     * @param storageState Данные браузера (cookies сессии)
     * @param hhVacancyId Номер вакансии на hh.ru: на одну вакансию приходится один отклик и один чат
     * @returns Сообщения всех авторов; пустой список, если чат по отклику ещё не появился
     */
    async readMessages(storageState: object, hhVacancyId: string): Promise<NegotiationMessagesResponse> {
        const api = await this.newApi(storageState);
        try {
            const location = await this.locateChat(api, hhVacancyId);
            if (!location.found) {
                return {status: 'ok', messages: []};
            }

            return {status: 'ok', messages: this.toMessages(await this.getJson(api, `${CHAT_DATA_PATH}?chatId=${encodeURIComponent(location.chatId)}`))};
        } finally {
            await api.dispose();
        }
    }

    /**
     * Находит номер переписки (отклика) на hh.ru по вакансии: на странице вакансии ссылки на переписку нет,
     * номер известен только чату.
     *
     * @param storageState Данные браузера (cookies сессии)
     * @param hhVacancyId Номер вакансии на hh.ru
     * @returns Номер переписки, если чат по отклику уже появился
     */
    async findTopicId(storageState: object, hhVacancyId: string): Promise<{found: true; topicId: string} | {found: false}> {
        const api = await this.newApi(storageState);
        try {
            const location = await this.locateChat(api, hhVacancyId);

            return location.found && location.topicId !== '' ? {found: true, topicId: location.topicId} : {found: false};
        } finally {
            await api.dispose();
        }
    }

    private async newApi(storageState: object): Promise<APIRequestContext> {
        return request.newContext({baseURL: chatikBaseUrl(), storageState: storageState as never, userAgent: USER_AGENT, extraHTTPHeaders: {'Accept-Language': BROWSER_LOCALE, Accept: 'application/json'}});
    }

    /** Ищет чат по номеру вакансии в списке чатов, новые первыми. */
    private async locateChat(api: APIRequestContext, hhVacancyId: string): Promise<ChatLocation> {
        let path = CHAT_LIST_PATH;
        for (let page = 0; page < MAX_CHAT_LIST_PAGES; ++page) {
            const list = this.objectAt(await this.getJson(api, path), 'chats');
            for (const chat of this.arrayAt(list, 'items')) {
                const resources = this.objectAt(chat, 'resources');
                if (this.arrayAt(resources, 'VACANCY').map(String).includes(hhVacancyId)) {
                    return {found: true, chatId: String(chat['id']), topicId: this.arrayAt(resources, 'NEGOTIATION_TOPIC').map(String)[0] ?? ''};
                }
            }
            const nextFrom = list['nextFrom'];
            if (typeof nextFrom !== 'string' || this.arrayAt(list, 'items').length === 0) {
                break;
            }
            path = `${CHAT_LIST_PATH}?from=${encodeURIComponent(nextFrom)}`;
        }

        return {found: false};
    }

    /** Переводит сообщения чата в формат процесса; служебные записи (вход и выход участников) пропускаются. */
    private toMessages(chatData: Record<string, unknown>): NegotiationMessage[] {
        const chat = this.objectAt(chatData, 'chat');
        const ownParticipantId = chat['currentParticipantId'];
        const messages: NegotiationMessage[] = [];
        for (const item of this.arrayAt(this.objectAt(chat, 'messages'), 'items')) {
            if (item['type'] !== 'SIMPLE' || typeof item['text'] !== 'string' || typeof item['creationTime'] !== 'string') {
                continue;
            }
            const sender: MessageSender = item['participantId'] === ownParticipantId ? 'applicant' : (this.objectAt(item, 'participantDisplay')['isBot'] === true ? 'bot' : 'employer');
            messages.push({id: String(item['id']), from: sender, text: item['text'], receivedAt: item['creationTime']});
        }

        return messages;
    }

    /** GET с разбором JSON; 401 и 403 — вход устарел. */
    private async getJson(api: APIRequestContext, path: string): Promise<Record<string, unknown>> {
        const response = await api.get(path);
        if (response.status() === 401 || response.status() === 403) {
            throw new AuthExpiredError();
        }
        if (!response.ok()) {
            throw new StepFailedError('чтение чата', `ответ ${response.status()}`);
        }
        try {
            return (await response.json()) as Record<string, unknown>;
        } catch {
            throw new StepFailedError('чтение чата', 'ответ не JSON');
        }
    }

    private objectAt(source: Record<string, unknown>, field: string): Record<string, unknown> {
        const value = source[field];

        return typeof value === 'object' && value !== null && !Array.isArray(value) ? (value as Record<string, unknown>) : {};
    }

    private arrayAt(source: Record<string, unknown>, field: string): Array<Record<string, unknown>> {
        const value = source[field];

        return Array.isArray(value) ? (value as Array<Record<string, unknown>>) : [];
    }
}
