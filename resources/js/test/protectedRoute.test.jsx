import { configureStore } from '@reduxjs/toolkit';
import { render, screen } from '@testing-library/react';
import { Provider } from 'react-redux';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { describe, expect, it } from 'vitest';
import authReducer, { finishAuthBootstrap, setCredentials } from '../store/authSlice';
import { ProtectedRoute } from '../routes';

const renderRoute = (user) => {
    const store = configureStore({ reducer: { auth: authReducer } });
    store.dispatch(finishAuthBootstrap());
    if (user) store.dispatch(setCredentials({ user }));

    render(
        <Provider store={store}>
            <MemoryRouter initialEntries={['/secure']}>
                <Routes>
                    <Route path="/login" element={<div>Login screen</div>} />
                    <Route path="/dashboard" element={<div>Dashboard screen</div>} />
                    <Route path="/reports" element={<div>Report Center screen</div>} />
                    <Route path="/secure" element={
                        <ProtectedRoute permission="users.view">
                            <div>Secure screen</div>
                        </ProtectedRoute>
                    } />
                </Routes>
            </MemoryRouter>
        </Provider>,
    );
};

describe('ProtectedRoute', () => {
    it('redirects an unauthenticated user to login', () => {
        renderRoute(null);
        expect(screen.getByText('Login screen')).toBeInTheDocument();
    });

    it('redirects a permission-denied user without clearing authentication', () => {
        renderRoute({ id: 1, permissions: ['dashboard.view'] });
        expect(screen.getByText('Dashboard screen')).toBeInTheDocument();
    });

    it('renders the route for an authorized user', () => {
        renderRoute({ id: 1, permissions: ['users.view'] });
        expect(screen.getByText('Secure screen')).toBeInTheDocument();
    });

    it('uses an authorized landing page for users with no dashboard permission', () => {
        renderRoute({ id: 1, permissions: ['report_center.view'] });
        expect(screen.getByText('Report Center screen')).toBeInTheDocument();
    });
});
