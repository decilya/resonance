import { create } from 'zustand';
import { persist } from 'zustand/middleware';

interface AuthState {
    token: string;
    setToken: (token: string) => void;
    clearToken: () => void;
}

/** Токен доступа к API: хранится только в браузере владельца, на сервер не отправляется нигде, кроме заголовка запросов. */
export const useAuthStore = create<AuthState>()(
    persist(
        (set) => ({
            token: '',
            setToken: (token) => set({ token: token.trim() }),
            clearToken: () => set({ token: '' }),
        }),
        { name: 'resonance-auth' },
    ),
);
