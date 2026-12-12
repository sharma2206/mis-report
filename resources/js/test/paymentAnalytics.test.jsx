import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { expect, it, vi } from 'vitest';
import PaymentAnalytics from '../pages/PaymentAnalytics';
import { analyticsApi } from '../services/api';

const filters = { branch: ['chromepet', 'oragadam'], globalFrom: '2026-11-01', globalTo: '2026-11-02' };
const { chart } = vi.hoisted(() => ({ chart: vi.fn(() => null) }));

vi.mock('react-redux', () => ({
    useSelector: selector => selector({ report: filters }),
}));
vi.mock('../components/layout/AppLayout', () => ({ AppLayout: ({ topbar, children }) => <>{topbar}{children}</> }));
vi.mock('../components/ui/EChart', async importOriginal => ({
    ...await importOriginal(),
    default: chart,
}));
vi.mock('../services/api', () => ({ analyticsApi: { collection: vi.fn() } }));

function renderPage() {
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(<QueryClientProvider client={client}><PaymentAnalytics /></QueryClientProvider>);
}

it('uses cashier amounts for the daily trend and sums standalone payment modes', async () => {
    analyticsApi.collection.mockResolvedValue({ data: { success: true, data: {
        total_collection: '1200.00',
        payment_modes: [
            { mode: 'CASH', amount: '250.00' },
            { mode: 'UPI', amount: '200.00' },
            { mode: 'CREDIT_CARD', amount: '300.00' },
            { mode: 'Insurance', amount: '100.00' },
            { mode: 'TPA', amount: '200.00' },
            { mode: 'CASH, UPI', amount: '200.00' },
            { mode: 'Cheque', amount: '-50.00' },
        ],
        by_patient_type: [{ patient_type: 'OP', amount: '1200.00' }],
        by_category: [{ category: 'Receipt', amount: '1250.00' }, { category: 'Refund', amount: '-50.00' }],
        daily_trend: [{ day: '2026-11-01', amount: '1250.00' }, { day: '2026-11-02', amount: '-50.00' }],
    } } });
    renderPage();

    const digital = (await screen.findByText('Digital Payments')).closest('article');
    expect(within(digital).getByText('₹500')).toBeVisible();
    expect(within(screen.getByText('Cash Collection').closest('article')).getByText('₹250')).toBeVisible();
    expect(within(screen.getByText('Insurance / TPA').closest('article')).getByText('₹300')).toBeVisible();
    expect(analyticsApi.collection).toHaveBeenCalledWith({ branch: filters.branch, from: filters.globalFrom, to: filters.globalTo });

    const series = chart.mock.calls.map(([props]) => props.option.series[0]);
    expect(series.find(({ type }) => type === 'line').data).toEqual([
        ['2026-11-01', 1250], ['2026-11-02', -50],
    ]);
    expect(series.some(({ type }) => type === 'pie')).toBe(false);
    expect(within(screen.getByRole('region', { name: 'Transaction category' })).getByText('-₹50')).toBeVisible();
});

it('shows a retryable error and distinguishes an empty collection report', async () => {
    analyticsApi.collection
        .mockRejectedValueOnce(new Error('Network error'))
        .mockResolvedValueOnce({ data: { success: true, data: { total_collection: 0, daily_trend: [] } } });
    renderPage();

    expect(await screen.findByRole('alert')).toHaveTextContent('Payment analytics could not be loaded.');
    await userEvent.click(screen.getByRole('button', { name: 'Retry' }));
    expect(await screen.findByRole('heading', { name: 'No collection data' })).toBeInTheDocument();
    expect(screen.queryByText('Total Collection')).toBeNull();
});
