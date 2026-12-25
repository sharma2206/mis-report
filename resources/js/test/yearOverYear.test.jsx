import { fireEvent, render, screen, within } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import { YearOverYearComparison } from '../components/dashboard/YearOverYearComparison';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { PageComparison } from '../components/dashboard/PageComparison';
import { analyticsApi } from '../services/api';

it('loads surgery comparisons on demand and reuses the unchanged year', async () => {
    const client = new QueryClient({ defaultOptions: { queries: { staleTime: 60000 } } });
    const request = vi.spyOn(analyticsApi, 'pageComparison').mockImplementation(async (_, { year }) => ({
        data: { data: [{ month: 1, label: 'Jan', surgeries: year - 2000 }] },
    }));
    try {
        render(<QueryClientProvider client={client}>
            <PageComparison module="surgery" branch={['chromepet']} to="2026-01-31" />
        </QueryClientProvider>);
        expect(request).not.toHaveBeenCalled();
        fireEvent.click(screen.getByRole('button', { name: 'Surgery comparison' }));
        expect(await screen.findByRole('row', { name: /Jan/ })).toHaveTextContent('2526');
        expect(request).toHaveBeenCalledWith('surgery', { branch: ['chromepet'], year: 2025 });
        fireEvent.change(screen.getByLabelText('Compare with'), { target: { value: '2024' } });
        expect(await screen.findByRole('row', { name: /Jan/ })).toHaveTextContent('2426');
        expect(request).toHaveBeenCalledTimes(3);
    } finally {
        request.mockRestore();
        client.clear();
    }
});

it('shows both years when OP data is missing and retains previous-only months', () => {
    const data = {
        year: 2026,
        current: [{ month: 1, label: 'Jan', revenue: '150', collections: 0 }],
        previous: [
            { month: '1', label: 'Jan', revenue: '100', collections: 0 },
            { month: 2, label: 'Feb', revenue: 80 },
        ],
    };
    render(<YearOverYearComparison data={data} year={2026} previousYear={2024} />);
    expect(screen.getByRole('columnheader', { name: '2024' })).toBeInTheDocument();
    const picker = screen.getByRole('combobox', { name: 'Comparison metric' });
    expect(picker).toHaveValue('collections');
    expect(screen.getByRole('row', { name: /Jan/ })).toHaveTextContent('₹0.00');
    fireEvent.change(picker, { target: { value: 'revenue' } });
    const january = within(screen.getByRole('row', { name: /Jan/ }));
    expect(january.getAllByRole('cell').map(cell => cell.textContent)).toEqual(
        ['₹100.00', '₹150.00', '₹50.00', '+50%']
    );
    expect(screen.getByRole('row', { name: /Feb/ })).toHaveTextContent('₹80.00');
});

it('keeps missing billing months separate from recorded zero values', () => {
    render(<YearOverYearComparison year={2026} previousYear={2025} data={{
        year: 2026,
        current: [{ month: 1, label: 'Jan', revenue: 0, patients: 0, has_data: false }],
        previous: [{ month: 1, label: 'Jan', revenue: 0, patients: 0, has_data: true }],
    }} />);
    expect(screen.getAllByRole('cell').map(cell => cell.textContent)).toEqual(['₹0.00', '—', '—', '—']);
});

it('allows changing both years even when no data matches', () => {
    const onYearsChange = vi.fn();
    render(<YearOverYearComparison year={2025} previousYear={2024} onYearsChange={onYearsChange} />);
    fireEvent.change(screen.getByLabelText('Compare with'), { target: { value: '2022' } });
    expect(onYearsChange).toHaveBeenCalledWith({ year: 2025, previousYear: 2022 });
    fireEvent.change(screen.getByLabelText('Report year'), { target: { value: '2023' } });
    expect(onYearsChange).toHaveBeenCalledWith({ year: 2023 });
});
