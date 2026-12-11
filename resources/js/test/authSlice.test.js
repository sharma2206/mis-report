import { configureStore } from '@reduxjs/toolkit';
import { describe, expect, it } from 'vitest';
import authReducer, {
    clearCredentials,
    finishAuthBootstrap,
    setCredentials,
} from '../store/authSlice';

const makeStore = () => configureStore({ reducer: { auth: authReducer } });

describe('authentication state', () => {
    it('starts unverified and becomes initialized after bootstrap', () => {
        const store = makeStore();
        expect(store.getState().auth.initialized).toBe(false);
        store.dispatch(finishAuthBootstrap());
        expect(store.getState().auth.initialized).toBe(true);
    });

    it('persists and clears authenticated user state', () => {
        const store = makeStore();
        store.dispatch(setCredentials({ user: { id: 1, permissions: ['dashboard.view'] } }));
        expect(store.getState().auth.user.id).toBe(1);
        expect(localStorage.getItem('mis_user')).toContain('dashboard.view');

        store.dispatch(clearCredentials());
        expect(store.getState().auth.user).toBeNull();
        expect(localStorage.getItem('mis_user')).toBeNull();
    });
});
