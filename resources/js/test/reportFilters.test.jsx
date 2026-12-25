import { configureStore } from '@reduxjs/toolkit';
import { act, fireEvent, render, renderHook, screen, waitFor } from '@testing-library/react';
import { Provider } from 'react-redux';
import { MemoryRouter, useSearchParams } from 'react-router-dom';
import { expect, it } from 'vitest';
import { usePageRange } from '../hooks/usePageRange';
import { useUrlFilters } from '../hooks/useUrlFilters';
import { PageDateBar } from '../components/ui/PageDateBar';
import { BranchPicker } from '../components/ui/BranchPicker';
import { useState } from 'react';
import report, { setGlobalRange } from '../store/reportSlice';
import { today } from '../utils/dateHelpers';

const initial = { from: '2026-01-01', to: '2026-01-31' };
const next = { from: '2026-02-01', to: '2026-02-28' };

it('selects one branch, keeps a minimum of one and restores all branches', () => {
    const options = ['East', 'West'].map(label => ({ label, value: label }));
    function Filter() {
        const [selected, setSelected] = useState(['all']);
        return <BranchPicker options={options} selected={selected} onChange={setSelected} />;
    }
    render(<Filter />);
    fireEvent.click(screen.getByRole('button', { name: 'Branches, All branches' }));
    fireEvent.click(screen.getByRole('button', { name: 'Only West' }));
    const trigger = screen.getByRole('button', { name: 'Branches, West' });
    expect(trigger).toHaveFocus();
    fireEvent.click(trigger);
    expect(screen.getByRole('checkbox', { name: 'West' })).toBeDisabled();
    fireEvent.click(screen.getByRole('button', { name: 'All branches' }));
    expect(screen.getByRole('checkbox', { name: 'East' })).toBeChecked();
    fireEvent.keyDown(trigger, { key: 'Escape' });
    expect(trigger).toHaveAttribute('aria-expanded', 'false');
});

it('lets a report use its own dates and explicitly share them with other reports', () => {
    const store = configureStore({ reducer: { report } });
    store.dispatch(setGlobalRange(initial));

    function ReportFilters() {
        const { from, to, setPageRange, resetPageRange, hasPageRange } = usePageRange();
        return <PageDateBar from={from} to={to} onRange={setPageRange} showBranch={false}
            onResetRange={hasPageRange ? resetPageRange : undefined} />;
    }

    render(<Provider store={store}><ReportFilters /></Provider>);
    fireEvent.click(screen.getByRole('button', { name: /^Date range/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Today' }));
    expect(store.getState().report.globalTo).toBe(initial.to);

    fireEvent.click(screen.getByRole('button', { name: 'Set as shared dates' }));
    expect(store.getState().report.globalTo).toBe(today());
    expect(screen.queryByRole('button', { name: 'Use shared dates' })).toBeNull();
});

it('inherits global dates and preserves a page override until it is cleared', () => {
    const store = configureStore({ reducer: { report } });
    store.dispatch(setGlobalRange(initial));
    const wrapper = ({ children }) => <Provider store={store}>{children}</Provider>;
    const { result } = renderHook(usePageRange, { wrapper });

    expect(result.current).toMatchObject(initial);
    act(() => store.dispatch(setGlobalRange(next)));
    expect(result.current).toMatchObject(next);
    act(() => result.current.setPageRange(initial));
    expect(result.current).toMatchObject(initial);
    expect(store.getState().report.globalTo).toBe(next.to);
    act(() => result.current.resetPageRange());
    expect(result.current).toMatchObject(next);
});

it('applies linked global filters and retains unrelated URL filters', async () => {
    const store = configureStore({ reducer: { report } });
    store.dispatch(setGlobalRange(initial));
    const wrapper = ({ children }) => (
        <Provider store={store}>
            <MemoryRouter initialEntries={['/financial?from=2026-02-01&to=2026-02-28&tab=collections']}>
                {children}
            </MemoryRouter>
        </Provider>
    );
    const { result } = renderHook(() => {
        useUrlFilters();
        return useSearchParams()[0];
    }, { wrapper });

    await waitFor(() => expect(store.getState().report.globalTo).toBe(next.to));
    expect(result.current.get('from')).toBe(next.from);
    act(() => store.dispatch(setGlobalRange(initial)));
    expect(result.current.get('to')).toBe(initial.to);
    expect(result.current.get('tab')).toBe('collections');
});
