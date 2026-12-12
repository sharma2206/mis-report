import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { expect, it, vi } from 'vitest';
import EncounterAnalytics from '../pages/EncounterAnalytics';
import { analyticsApi } from '../services/api';

vi.mock('react-redux', () => ({
    useSelector: selector => selector({ report: { branch: ['chromepet', 'oragadam'] } }),
}));
vi.mock('../hooks/usePageRange', () => ({
    usePageRange: () => ({ from: '2026-11-01', to: '2026-11-02' }),
}));
vi.mock('../components/layout/AppLayout', () => ({ AppLayout: ({ children }) => children }));
vi.mock('../components/ui/PageDateBar', () => ({ PageDateBar: () => null }));
vi.mock('../components/ui/EChart', async importOriginal => ({
    ...await importOriginal(),
    default: () => null,
}));
vi.mock('../services/api', () => ({ analyticsApi: { encounters: vi.fn() } }));

it('loads the chosen branches and dates and switches the daily breakdown to revenue', async () => {
    const totals = {
        OP: { volume: 4, revenue: 800 },
        IP: { volume: 2, revenue: 1000 },
        ER: { volume: 1, revenue: -200 },
    };
    analyticsApi.encounters.mockResolvedValue({ data: { data: {
        totals,
        daily: [{ day: '2026-11-02', ...totals }],
    } } });

    render(
        <QueryClientProvider client={new QueryClient()}>
            <EncounterAnalytics />
        </QueryClientProvider>,
    );
    const table = await screen.findByRole('table');
    expect(analyticsApi.encounters).toHaveBeenCalledWith({
        branch: ['chromepet', 'oragadam'], from: '2026-11-01', to: '2026-11-02',
    });
    expect(within(table).getByRole('columnheader', { name: 'OP visits' })).toBeVisible();
    expect(within(table).getByRole('cell', { name: '4' })).toBeVisible();

    await userEvent.click(screen.getByRole('button', { name: 'Net billed revenue' }));
    expect(screen.getByRole('heading', { name: 'Daily net billed revenue' })).toBeVisible();
    expect(within(table).getByRole('cell', { name: '-₹200' })).toBeVisible();
});
