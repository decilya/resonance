import {readFileSync} from 'node:fs';

/** Адреса элементов страниц hh.ru. Хранятся в `selectors.json`: при смене разметки правится только он (TZ 13). */
export interface Selectors {
    verified: boolean;
    authCookie: string;
    urls: {login: string; resumes: string; session: string};
    captcha: string;
    loggedIn: string;
    login: {accountTypeStep: string; accountTypeApplicant: string; accountTypeContinue: string; phoneTab: string; emailTab: string; contactInput: string; requestCodeButton: string; codeInput: string; submitCodeButton: string; codeError: string;
        passwordTab: string; passwordInput: string; passwordSubmitButton: string; passwordError: string};
    reply: {
        alreadyApplied: string; replyButton: string; resumeOption: string; letterToggle: string; letterInput: string; submitButton: string;
        success: string; limit: string;
    };
    resumes: {card: string; link: string; idPattern: string; title: string};
}

/** Читает набор адресов: «hh» — настоящий сайт, «stub» — заглушка. */
export function loadSelectors(profile: 'hh' | 'stub'): Selectors {
    const fileName = profile === 'stub' ? 'selectors.stub.json' : 'selectors.json';

    return JSON.parse(readFileSync(new URL(`./${fileName}`, import.meta.url), 'utf8')) as Selectors;
}
