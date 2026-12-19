import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it } from 'vitest';
import { useAuthStore } from '../stores/authStore';
import { TokenGate } from './TokenGate';

describe('TokenGate', () => {
    beforeEach(() => useAuthStore.setState({ token: '' }));

    it('без токена просит ввести его, с токеном пускает внутрь', async () => {
        render(<TokenGate><p>Внутри</p></TokenGate>);

        expect(screen.queryByText('Внутри')).not.toBeInTheDocument();
        await userEvent.type(screen.getByLabelText('Токен доступа к API'), '  abc  ');
        await userEvent.click(screen.getByRole('button', { name: 'Войти' }));

        expect(screen.getByText('Внутри')).toBeInTheDocument();
        expect(useAuthStore.getState().token).toBe('abc');
    });
});
