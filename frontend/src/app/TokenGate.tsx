import { useState, type FormEvent, type ReactNode } from 'react';
import { useAuthStore } from '../stores/authStore';

/** Пока токен доступа не введён, показывает форму ввода; после ввода — приложение. */
export function TokenGate({ children }: { children: ReactNode }) {
    const token = useAuthStore((state) => state.token);
    const setToken = useAuthStore((state) => state.setToken);
    const [draft, setDraft] = useState('');

    if (token !== '') {
        return <>{children}</>;
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        setToken(draft);
    }

    return (
        <form className="card" onSubmit={submit}>
            <h1>Резонанс</h1>
            <label>
                Токен доступа к API
                <input type="password" autoComplete="off" value={draft} onChange={(event) => setDraft(event.target.value)} required />
            </label>
            <button type="submit">Войти</button>
        </form>
    );
}
