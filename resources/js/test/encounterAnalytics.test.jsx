import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, useLocation } from 'react-router-dom';
import { expect, it, vi } from 'vitest';
import EncounterAnalytics from '../pages/EncounterAnalytics';
import { analyticsApi } from '../services/api';

vi.mock('react-redux', () => ({
    useSelector: selector => selector({ report: { branch: ['chromepet', 'oragadam'] } }),
}));
vi.mock('../hooks/usePageRange', () => ({
    usePageRange: () => ({ from: '2026-11-01', to: '2026-11-02' }),
}));
vi.mock('../hooks/usePermissions', () => ({ usePermissions: () => ({ can: () => true }) }));
vi.mock('../components/layout/AppLayout', () => ({ AppLayout: ({ children }) => children }));
vi.mock('../components/ui/PageDateBar', () => ({ PageDateBar: () => null }));
vi.mock('../components/ui/EChart', async importOriginal => ({
    ...await importOriginal(),
    default: () => null,
}));
vi.mock('../services/api', () => ({ analyticsApi: { encounters: vi.fn(), encounterBreakdowns: vi.fn(), drilldown: vi.fn() } }));

function SearchParams() {
    return <output aria-label="URL query">{useLocation().search}</output>;
}

it('shows separate care settings with shared filters and opens the selected daily drilldown', async () => {
    const totals = {
        OP: { volume: 4, revenue: 800 },
        IP: { volume: 2, revenue: 1000 },
        ER: { volume: 1, revenue: -200 },
    };
    analyticsApi.encounters.mockResolvedValue({ data: { data: {
        totals,
        ip_discharges: 3,
        daily: [{ day: '2026-11-02', ...totals, ip_discharges: 3 }],
    } } });
    analyticsApi.drilldown.mockResolvedValue({ data: { success: true, data: {
        data: [{ bill_no: 'ER-123' }], current_page: 1, per_page: 25, total: 1, last_page: 1,
    } } });
    analyticsApi.encounterBreakdowns.mockImplementation(async setting => ({ data: { data: {
        groups: {
            departments: [{ category: `${setting.toUpperCase()} department`, records: 1 }],
            ...(setting === 'ip' ? { wards: [{ category: 'General Ward', records: 1 }] } : {}),
        },
        indicators: { average_los: 2.5, los_records: 1, short_stays: 1 },
        group_limit: 20,
    } } }));

    render(
        <QueryClientProvider client={new QueryClient()}>
            <MemoryRouter initialEntries={['/encounter-analytics?source=reports']}>
                <EncounterAnalytics />
                <SearchParams />
            </MemoryRouter>
        </QueryClientProvider>,
    );
    const dailyTable = async key => within(await screen.findByRole('region', { name: `Daily ${key} breakdown` })).getByRole('table');
    const table = await dailyTable('OP');
    expect(analyticsApi.encounters).toHaveBeenCalledWith({
        branch: ['chromepet', 'oragadam'], from: '2026-11-01', to: '2026-11-02',
    });
    expect(within(table).getByRole('columnheader', { name: 'OP visits' })).toBeVisible();
    expect(within(table).queryByRole('columnheader', { name: 'IP discharges' })).not.toBeInTheDocument();
    expect(within(table).getByRole('cell', { name: '4' })).toBeVisible();
    expect(await screen.findByText('OP department')).toBeVisible();

    const tabs = screen.getByRole('navigation', { name: 'Analytics sections' });
    const ipTab = within(tabs).getByRole('button', { name: 'IP Analytics' });
    await userEvent.click(ipTab);
    expect(ipTab).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByLabelText('URL query')).toHaveTextContent('?source=reports&tab=ip');
    const ipTable = await dailyTable('IP');
    expect(within(ipTable).getByRole('columnheader', { name: 'IP discharges' })).toBeVisible();
    expect(within(ipTable).getByRole('button', { name: /view ip discharges for/i })).toHaveTextContent('3');
    expect(within(ipTable).queryByRole('columnheader', { name: 'OP visits' })).not.toBeInTheDocument();
    expect(await screen.findByText('2.5 days')).toBeVisible();
    await userEvent.click(screen.getByRole('button', { name: 'Ward' }));
    expect(await screen.findByText('General Ward')).toBeVisible();

    await userEvent.click(within(tabs).getByRole('button', { name: 'ER Analytics' }));
    await userEvent.click(screen.getByRole('button', { name: 'Net billed revenue' }));
    expect(screen.getByRole('heading', { name: 'Daily net billed revenue' })).toBeVisible();
    const erTable = await dailyTable('ER');
    expect(within(erTable).getByRole('cell', { name: '-₹200' })).toBeVisible();
    await userEvent.click(within(erTable).getByRole('button', { name: /view er net billed revenue for/i }));
    const drawer = await screen.findByRole('dialog', { name: 'ER net billed revenue' });
    expect(await within(drawer).findByText('ER-123')).toBeInTheDocument();
    expect(analyticsApi.drilldown).toHaveBeenCalledWith('er-revenue', {
        branch: ['chromepet', 'oragadam'], from: '2026-11-02', to: '2026-11-02', page: 1, limit: 25,
    });
    expect(analyticsApi.encounterBreakdowns).toHaveBeenCalledWith('er', {
        branch: ['chromepet', 'oragadam'], from: '2026-11-01', to: '2026-11-02',
    });
});
