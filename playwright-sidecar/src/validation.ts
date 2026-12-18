import {InvalidRequestError} from './errors.js';
import type {
    CheckSessionRequest, ContactType, NegotiationMessagesRequest, PasswordLoginRequest, ResumesRequest, SendReplyRequest, StartLoginRequest, VerifyLoginRequest,
} from './domain.js';

type JsonObject = Record<string, unknown>;

function asObject(body: unknown): JsonObject {
    if (typeof body !== 'object' || body === null || Array.isArray(body)) {
        throw new InvalidRequestError('Тело запроса должно быть JSON-объектом');
    }
    return body as JsonObject;
}

function requireString(body: JsonObject, field: string, allowEmpty = false): string {
    const value = body[field];
    if (typeof value !== 'string' || (!allowEmpty && value === '')) {
        throw new InvalidRequestError(`Поле ${field} обязательно и должно быть непустой строкой`);
    }
    return value;
}

function requireContactType(body: JsonObject): ContactType {
    const value = body['contactType'];
    if (value !== 'phone' && value !== 'email') {
        throw new InvalidRequestError('Поле contactType должно быть phone или email');
    }
    return value;
}

function rejectUnknown(body: JsonObject, allowed: string[]): void {
    for (const field of Object.keys(body)) {
        if (!allowed.includes(field)) {
            throw new InvalidRequestError(`Неизвестное поле ${field}`);
        }
    }
}

export function parseStartLogin(body: unknown): StartLoginRequest {
    const fields = asObject(body);
    return {contactType: requireContactType(fields), contactValue: requireString(fields, 'contactValue')};
}

export function parseVerifyLogin(body: unknown): VerifyLoginRequest {
    const fields = asObject(body);
    return {
        contactType: requireContactType(fields),
        contactValue: requireString(fields, 'contactValue'),
        loginState: requireString(fields, 'loginState'),
        code: requireString(fields, 'code'),
    };
}

export function parsePasswordLogin(body: unknown): PasswordLoginRequest {
    const fields = asObject(body);
    rejectUnknown(fields, ['contactType', 'contactValue', 'password']);

    return {contactType: requireContactType(fields), contactValue: requireString(fields, 'contactValue'), password: requireString(fields, 'password')};
}

export function parseCheckSession(body: unknown): CheckSessionRequest {
    return {storageState: requireString(asObject(body), 'storageState')};
}

export function parseSendReply(body: unknown): SendReplyRequest {
    const fields = asObject(body);
    rejectUnknown(fields, ['storageState', 'vacancyUrl', 'letterText', 'hhResumeId']);
    const vacancyUrl = requireString(fields, 'vacancyUrl');
    try {
        new URL(vacancyUrl);
    } catch {
        throw new InvalidRequestError('Поле vacancyUrl должно быть адресом');
    }
    const hhResumeId = fields['hhResumeId'];
    if (hhResumeId !== null && typeof hhResumeId !== 'string') {
        throw new InvalidRequestError('Поле hhResumeId должно быть строкой или null');
    }
    return {storageState: requireString(fields, 'storageState'), vacancyUrl, letterText: requireString(fields, 'letterText'), hhResumeId: hhResumeId ?? null};
}

export function parseNegotiationMessages(body: unknown): NegotiationMessagesRequest {
    const fields = asObject(body);
    rejectUnknown(fields, ['storageState', 'hhNegotiationId']);
    return {storageState: requireString(fields, 'storageState'), hhNegotiationId: requireString(fields, 'hhNegotiationId')};
}

export function parseResumes(body: unknown): ResumesRequest {
    return {storageState: requireString(asObject(body), 'storageState')};
}
