import type {
    CheckSessionRequest, CheckSessionResponse, NegotiationMessagesRequest, NegotiationMessagesResponse, PasswordLoginRequest, PasswordLoginResponse, ResumesRequest, ResumesResponse,
    SendReplyRequest, SendReplyResponse, StartLoginRequest, StartLoginResponse, VerifyLoginRequest, VerifyLoginResponse,
} from '../domain.js';

/**
 * Всё, что процесс умеет делать на hh.ru. HTTP-слой знает только этот интерфейс: браузерный драйвер и детерминированная
 * заглушка взаимозаменяемы. Драйвер возвращает итог сценария; «капча», «вход устарел» и сломанный шаг он сообщает
 * исключениями CaptchaDetectedError, AuthExpiredError и StepFailedError.
 */
export interface HhDriver {
    startLogin(request: StartLoginRequest): Promise<StartLoginResponse>;
    verifyLogin(request: VerifyLoginRequest): Promise<VerifyLoginResponse>;
    loginWithPassword(request: PasswordLoginRequest): Promise<PasswordLoginResponse>;
    checkSession(request: CheckSessionRequest): Promise<CheckSessionResponse>;
    sendReply(request: SendReplyRequest): Promise<SendReplyResponse>;
    fetchNegotiationMessages(request: NegotiationMessagesRequest): Promise<NegotiationMessagesResponse>;
    fetchResumes(request: ResumesRequest): Promise<ResumesResponse>;
}
