import type {
    CheckSessionRequest, CheckSessionResponse, NegotiationMessagesRequest, NegotiationMessagesResponse, PasswordLoginRequest, PasswordLoginResponse, ResumesRequest, ResumesResponse,
    SendReplyRequest, SendReplyResponse, StartLoginRequest, StartLoginResponse, VerifyLoginRequest, VerifyLoginResponse,
} from '../domain.js';
import type {HhDriver} from './driver.js';

/**
 * Драйвер без браузера: детерминированные ответы по значениям запроса. Нужен контрактным тестам (в том числе PHP-клиентов):
 * формы ответов процесса проверяются без hh.ru и без Chromium. Сценарии задаются «волшебными» входными значениями.
 */
export class StubDriver implements HhDriver {
    async startLogin(request: StartLoginRequest): Promise<StartLoginResponse> {
        if (request.contactValue.endsWith('0001')) {
            return {status: 'captcha'};
        }
        if (request.contactValue.endsWith('0002')) {
            return {status: 'error', message: 'Заглушка: вход недоступен'};
        }

        return {status: 'code_sent', loginState: Buffer.from(JSON.stringify({stub: true, contact: request.contactValue})).toString('base64')};
    }

    async verifyLogin(request: VerifyLoginRequest): Promise<VerifyLoginResponse> {
        if (request.loginState === 'lost') {
            return {status: 'error', message: 'Состояние входа утеряно: запросите код заново'};
        }
        if (request.code === '000000') {
            return {
                status: 'connected',
                storageState: JSON.stringify({cookies: [{name: 'hhtoken', value: 'stub-token', domain: 'hh.ru', path: '/', expires: 1893456000}], origins: []}),
                expiresAt: '2030-01-01T00:00:00+00:00',
            };
        }
        if (request.code === '222222') {
            return {status: 'captcha'};
        }

        return {status: 'invalid_code'};
    }

    async loginWithPassword(request: PasswordLoginRequest): Promise<PasswordLoginResponse> {
        if (request.contactValue.endsWith('0002')) {
            return {status: 'error', message: 'Заглушка: вход недоступен'};
        }
        switch (request.password) {
            case 'correct-password':
                return {
                    status: 'connected',
                    storageState: JSON.stringify({cookies: [{name: 'hhtoken', value: 'stub-token', domain: 'hh.ru', path: '/', expires: 1893456000}], origins: []}),
                    expiresAt: '2030-01-01T00:00:00+00:00',
                };
            case 'needs-code':
                return {status: 'code_required', loginState: Buffer.from(JSON.stringify({stub: true, contact: request.contactValue})).toString('base64')};
            case 'captcha':
                return {status: 'captcha'};
            default:
                return {status: 'invalid_credentials'};
        }
    }

    async checkSession(request: CheckSessionRequest): Promise<CheckSessionResponse> {
        if (request.storageState.includes('expired')) {
            return {status: 'auth_expired'};
        }
        if (request.storageState.includes('broken')) {
            return {status: 'error', message: 'Заглушка: страница не открылась'};
        }

        return {status: 'ok'};
    }

    async sendReply(request: SendReplyRequest): Promise<SendReplyResponse> {
        const lastSegment = request.vacancyUrl.split('/').pop() ?? '';
        switch (lastSegment) {
            case 'dup': return {status: 'duplicate'};
            case 'limit': return {status: 'limit'};
            case 'captcha': return {status: 'captcha'};
            case 'expired': return {status: 'auth_expired'};
            case 'boom': return {status: 'error', message: 'Заглушка: шаг не удался'};
            default: return {status: 'sent', negotiationId: `stub-neg-${lastSegment}`};
        }
    }

    async fetchNegotiationMessages(request: NegotiationMessagesRequest): Promise<NegotiationMessagesResponse> {
        switch (request.hhNegotiationId) {
            case 'captcha': return {status: 'captcha'};
            case 'expired': return {status: 'auth_expired'};
            case 'boom': return {status: 'error', message: 'Заглушка: переписка не открылась'};
            case 'empty': return {status: 'ok', messages: []};
            default:
                return {
                    status: 'ok',
                    messages: [
                        {id: `${request.hhNegotiationId}-1`, from: 'applicant', text: 'Здравствуйте! Отправил отклик.', receivedAt: '2026-12-16T09:00:00+00:00'},
                        {id: `${request.hhNegotiationId}-2`, from: 'employer', text: 'Приглашаем на собеседование', receivedAt: '2026-12-16T10:30:00+00:00'},
                    ],
                };
        }
    }

    async fetchResumes(request: ResumesRequest): Promise<ResumesResponse> {
        if (request.storageState.includes('expired')) {
            return {status: 'auth_expired'};
        }

        return {status: 'ok', resumes: [{hhResumeId: 'stub-resume-1', title: 'PHP-разработчик', text: 'Пять лет PHP, Symfony, Kafka'}]};
    }
}
