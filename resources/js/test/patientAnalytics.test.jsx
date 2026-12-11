import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, within } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import PatientAnalytics from '../pages/PatientAnalytics';

vi.mock('react-redux', () => ({
    useSelector: selector => selector({ auth: { user: {} }, report: { branch: 'chromepet' } }),
}));
vi.mock('../hooks/usePageRange', () => ({
    usePageRange: () => ({ from: '2026-12-01', to: '2026-12-11' }),
}));
vi.mock('../components/layout/AppLayout', () => ({ AppLayout: ({ children }) => children }));
vi.mock('../components/ui/PageHeader', () => ({ PageHeader: () => null }));
vi.mock('../components/ui/PageDateBar', () => ({ PageDateBar: () => null }));
vi.mock('../components/ui/EChart', () => ({
    default: ({ option }) => <output>{JSON.stringify(option)}</output>,
}));
vi.mock('../services/api', () => {
    const response = data => Promise.resolve({ data: { success: true, data } });

    return {
        analyticsApi: {
            ipDemographics: () => response({
                total: 2,
                avg_los_days: 0,
                mlc_count: 0,
                by_age_group: [{ label: '19-40', count: 2 }],
            }),
            opMetrics: () => response({ total_visits: 5 }),
            admissions: () => response({
                by_gender: [{ gender: 'Female', count: 2 }],
                by_payer_type: [{ payer_type: 'Insurance', count: 2 }],
                by_dept: [{ department: 'Cardiology', count: 2 }],
                by_source: [{ admission_source: 'Emergency', count: 2 }],
            }),
        },
    };
});

it('renders admission chart labels and counts from the analytics responses', async () => {
    render(
        <QueryClientProvider client={new QueryClient()}>
            <PatientAnalytics />
        </QueryClientProvider>,
    );

    const chart = async title => {
        const section = screen.getByRole('heading', { name: title }).closest('section');
        return JSON.parse((await within(section).findByRole('status')).textContent);
    };

    expect((await chart('Age Group Distribution')).xAxis.data).toEqual(['19-40']);
    expect((await chart('Gender Distribution')).series[0].data[0]).toMatchObject({ name: 'Female', value: 2 });
    expect((await chart('Payer Type Distribution')).series[0].data[0]).toMatchObject({ name: 'Insurance', value: 2 });

    const department = await chart('Admissions by Department');
    expect(department.yAxis.data).toEqual(['Cardiology']);
    expect(department.series[0].data[0].value).toBe(2);

    const source = await chart('Admission Source / Referral');
    expect(source.yAxis.data).toEqual(['Emergency']);
    expect(source.series[0].data[0].value).toBe(2);

    expect(within(screen.getByText('Avg LOS').closest('article')).getByText('0d')).toBeVisible();
    expect(within(screen.getByText('MLC Cases').closest('article')).getByText('0')).toBeVisible();
});
