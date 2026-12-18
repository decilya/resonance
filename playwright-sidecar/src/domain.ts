// Формы ответов процесса. Совпадают со схемами docs/schemas/sidecar/*.json.

export type ContactType = 'phone' | 'email';

export type StartLoginResponse =
    | {status: 'code_sent'; loginState: string}
    | {status: 'captcha'}
    | {status: 'error'; message: string};

export type VerifyLoginResponse =
    | {status: 'connected'; storageState: string; expiresAt?: string}
    | {status: 'invalid_code'}
    | {status: 'captcha'}
    | {status: 'error'; message: string};

export type PasswordLoginResponse =
    | {status: 'connected'; storageState: string; expiresAt?: string}
    | {status: 'invalid_credentials'}
    | {status: 'code_required'; loginState: string}
    | {status: 'captcha'}
    | {status: 'error'; message: string};

export type CheckSessionResponse =
    | {status: 'ok'}
    | {status: 'auth_expired'}
    | {status: 'error'; message: string};

export type SendReplyResponse =
    | {status: 'sent'; negotiationId?: string}
    | {status: 'duplicate'}
    | {status: 'limit'}
    | {status: 'captcha'}
    | {status: 'auth_expired'}
    | {status: 'error'; message: string};

export type MessageSender = 'employer' | 'bot' | 'system' | 'applicant';

export interface NegotiationMessage {
    id: string;
    from: MessageSender;
    text: string;
    receivedAt: string;
}

export type NegotiationMessagesResponse =
    | {status: 'ok'; messages: NegotiationMessage[]}
    | {status: 'captcha'}
    | {status: 'auth_expired'}
    | {status: 'error'; message: string};

export interface ResumeInfo {
    hhResumeId: string;
    title: string;
    text: string;
}

export type ResumesResponse =
    | {status: 'ok'; resumes: ResumeInfo[]}
    | {status: 'captcha'}
    | {status: 'auth_expired'}
    | {status: 'error'; message: string};

export interface StartLoginRequest {contactType: ContactType; contactValue: string}
export interface VerifyLoginRequest {contactType: ContactType; contactValue: string; loginState: string; code: string}
export interface PasswordLoginRequest {contactType: ContactType; contactValue: string; password: string}
export interface CheckSessionRequest {storageState: string}
export interface SendReplyRequest {storageState: string; vacancyUrl: string; letterText: string; hhResumeId: string | null}
export interface NegotiationMessagesRequest {storageState: string; hhNegotiationId: string}
export interface ResumesRequest {storageState: string}
