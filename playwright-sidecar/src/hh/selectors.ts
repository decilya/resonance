import {readFileSync} from 'node:fs';
import type {MessageSender} from '../domain.js';

/** Адреса элементов страниц hh.ru. Хранятся в `selectors.json`: при смене разметки правится только он (TZ 13). */
export interface Selectors {
    verified: boolean;
    authCookie: string;
    urls: {login: string; negotiation: string; resumes: string; session: string};
    captcha: string;
    loggedIn: string;
    login: {accountTypeStep: string; accountTypeApplicant: string; accountTypeContinue: string; phoneTab: string; emailTab: string; contactInput: string; requestCodeButton: string; codeInput: string; submitCodeButton: string; codeError: string;
        passwordTab: string; passwordInput: string; passwordSubmitButton: string; passwordError: string};
    reply: {
        alreadyApplied: string; replyButton: string; resumeOption: string; letterToggle: string; letterInput: string; submitButton: string;
        success: string; limit: string; negotiationLink: string; negotiationIdPattern: string;
    };
    negotiation: {messageRow: string; idAttribute: string; senderAttribute: string; senderMap: Record<string, MessageSender>; text: string; timeAttribute: string};
    resumes: {card: string; link: string; idPattern: string; title: string};
}

/** Читает набор адресов: «hh» — настоящий сайт, «stub» — заглушка. */
export function loadSelectors(profile: 'hh' | 'stub'): Selectors {
    const fileName = profile === 'stub' ? 'selectors.stub.json' : 'selectors.json';

    return JSON.parse(readFileSync(new URL(`./${fileName}`, import.meta.url), 'utf8')) as Selectors;
}
