import { useState, type FormEvent } from 'react';
import { useConnectHh, useHhStatus } from '../api/queries';
import type { ContactType } from '../api/schemas/hh';
import { formatDateTime } from '../lib/format';
import { MutationError, QueryState } from '../widgets/QueryState';

type Method = 'code' | 'password' | 'import';

const METHOD_LABELS: Record<Method, string> = {
    code: 'По коду из сообщения',
    password: 'По логину и паролю',
    import: 'Вставкой данных браузера',
};

export function ConnectPage() {
    const status = useHhStatus();
    const connect = useConnectHh();
    const [method, setMethod] = useState<Method>('code');
    const [contactType, setContactType] = useState<ContactType>('phone');
    const [contactValue, setContactValue] = useState('');
    const [password, setPassword] = useState('');
    const [storageStateJson, setStorageStateJson] = useState('');
    const [code, setCode] = useState('');
    const [acceptRisk, setAcceptRisk] = useState(false);
    const [codeRequested, setCodeRequested] = useState(false);

    const credentials = { contactType, contactValue, acceptRisk };

    function submitFirstStep(event: FormEvent) {
        event.preventDefault();
        if (method === 'code') {
            connect.requestCode.mutate(credentials, { onSuccess: () => setCodeRequested(true) });
        } else if (method === 'password') {
            connect.loginWithPassword.mutate({ ...credentials, password }, {
                onSuccess: (result) => {
                    setPassword('');
                    setCodeRequested(result.status === 'code_required');
                },
            });
        } else {
            connect.importSession.mutate({ storageStateJson, acceptRisk }, { onSuccess: () => setStorageStateJson('') });
        }
    }

    function submitCode(event: FormEvent) {
        event.preventDefault();
        connect.verifyCode.mutate(code, { onSuccess: () => setCodeRequested(false) });
    }

    const lastError = connect.requestCode.error ?? connect.loginWithPassword.error ?? connect.importSession.error;

    return (
        <section>
            <h1>Подключение hh.ru</h1>
            <QueryState query={status}>
                {(hh) =>
                    hh.connected ? (
                        <div className="card">
                            <p>
                                <strong>hh.ru подключён</strong>
                                {hh.expiresAt !== null && <> до {formatDateTime(hh.expiresAt)}</>}
                            </p>
                            <button type="button" onClick={() => connect.disconnect.mutate()} disabled={connect.disconnect.isPending}>
                                Отключить
                            </button>
                            <MutationError error={connect.disconnect.error} />
                        </div>
                    ) : (
                        <p>hh.ru не подключён.</p>
                    )
                }
            </QueryState>

            <form className="card" onSubmit={submitFirstStep}>
                <fieldset>
                    <legend>Способ входа</legend>
                    {(Object.keys(METHOD_LABELS) as Method[]).map((option) => (
                        <label key={option}>
                            <input type="radio" name="method" checked={method === option} onChange={() => setMethod(option)} />
                            {METHOD_LABELS[option]}
                        </label>
                    ))}
                </fieldset>

                {method !== 'import' && (
                    <>
                        <fieldset>
                            <legend>Чем входите на hh.ru</legend>
                            <label><input type="radio" name="contactType" checked={contactType === 'phone'} onChange={() => setContactType('phone')} />Телефон</label>
                            <label><input type="radio" name="contactType" checked={contactType === 'email'} onChange={() => setContactType('email')} />Почта</label>
                        </fieldset>
                        <label>
                            {contactType === 'phone' ? 'Номер телефона' : 'Адрес почты'}
                            <input value={contactValue} onChange={(event) => setContactValue(event.target.value)} required />
                        </label>
                    </>
                )}
                {method === 'password' && (
                    <label>
                        Пароль
                        <input type="password" autoComplete="off" value={password} onChange={(event) => setPassword(event.target.value)} required />
                    </label>
                )}
                {method === 'import' && (
                    <label>
                        Данные браузера (JSON с cookies hh.ru)
                        <textarea rows={6} value={storageStateJson} onChange={(event) => setStorageStateJson(event.target.value)} required />
                    </label>
                )}
                <label>
                    <input type="checkbox" checked={acceptRisk} onChange={(event) => setAcceptRisk(event.target.checked)} />
                    Понимаю: соглашение hh.ru запрещает массовые отклики, риск блокировки аккаунта на мне
                </label>
                <button type="submit">{method === 'code' ? 'Получить код' : method === 'password' ? 'Войти' : 'Подключить'}</button>
                <MutationError error={lastError} />
            </form>

            {codeRequested && (
                <form className="card" onSubmit={submitCode}>
                    <label>
                        Код из сообщения
                        <input value={code} onChange={(event) => setCode(event.target.value)} inputMode="numeric" required />
                    </label>
                    <button type="submit">Подтвердить код</button>
                    <MutationError error={connect.verifyCode.error} />
                </form>
            )}
        </section>
    );
}
