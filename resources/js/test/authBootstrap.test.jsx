import { configureStore } from '@reduxjs/toolkit';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Provider } from 'react-redux';
import { expect, it, vi } from 'vitest';
import { AuthBootstrap } from '../components/auth/AuthBootstrap';
import { authApi } from '../services/api';
import authReducer from '../store/authSlice';

vi.mock('../services/api', () => ({ authApi: { me: vi.fn() } }));

it('waits for a verified session after a connection failure and allows retry', async () => {
    authApi.me.mockRejectedValueOnce(new Error('Connection unavailable'))
        .mockResolvedValueOnce({ data: { data: { id: 1, name: 'Report user' } } });
    const store = configureStore({
        reducer: { auth: authReducer },
        preloadedState: { auth: { user: { id: 1 }, loading: true, initialized: false } },
    });
    const user = userEvent.setup();

    render(
        <Provider store={store}>
            <AuthBootstrap><div>Reporting workspace</div></AuthBootstrap>
        </Provider>,
    );

    expect(await screen.findByRole('alert')).toHaveTextContent('Your session could not be verified');
    expect(screen.queryByText('Reporting workspace')).not.toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Retry connection' }));
    expect(await screen.findByText('Reporting workspace')).toBeInTheDocument();
});
