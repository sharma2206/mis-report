import { useQuery } from '@tanstack/react-query';
import { Activity, BedDouble, HeartPulse, Stethoscope } from 'lucide-react';
import { useState } from 'react';
import { useSelector } from 'react-redux';
import { AppLayout } from '../components/layout/AppLayout';
import EChart, { axisLabel, tooltipCount } from '../components/ui/EChart';
import { EmptyState } from '../components/ui/EmptyState';
import { KpiCard } from '../components/ui/KpiCard';
import { PageDateBar } from '../components/ui/PageDateBar';
import { PageHeader } from '../components/ui/PageHeader';
import { Section } from '../components/ui/Section';
import { ChartSkeleton } from '../components/ui/Skeleton';
import { PaginatedRows } from '../components/ui/TablePagination';
import { usePageRange } from '../hooks/usePageRange';
import { analyticsApi } from '../services/api';
import { selectBranch } from '../store/reportSlice';
import { formatDisplayDate } from '../utils/dateHelpers';

const settings = [
    { key: 'OP', label: 'OP visits', icon: Stethoscope, color: '#2563eb' },
    { key: 'IP', label: 'IP admissions', icon: BedDouble, color: '#7c3aed' },
    { key: 'ER', label: 'ER visits', icon: HeartPulse, color: '#0f766e' },
];

const metrics = [
    { key: 'volume', label: 'Patient volume' },
    { key: 'revenue', label: 'Net billed revenue' },
];
const number = new Intl.NumberFormat('en-IN');
const rupees = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', minimumFractionDigits: 0 });
const shortRupees = new Intl.NumberFormat('en-IN', { notation: 'compact', style: 'currency', currency: 'INR' });
const chartDate = new Intl.DateTimeFormat('en-IN', { day: 'numeric', month: 'short', timeZone: 'UTC' });

export default function EncounterAnalytics() {
    const branch = useSelector(selectBranch);
    const { from, to, setPageRange, resetPageRange, hasPageRange } = usePageRange();
    const [metric, setMetric] = useState('volume');

    const enabled = Boolean(from && to && from <= to);
    const { data, isLoading, isFetching, isError, refetch } = useQuery({
        queryKey: ['encounter-analytics', branch, from, to],
        queryFn: async () => {
            const response = await analyticsApi.encounters({ branch: branch.length ? branch : 'all', from, to });
            return response.data.data;
        },
        enabled,
    });

    const revenue = metric === 'revenue';
    const formatter = revenue ? rupees : number;
    const days = data?.daily ?? [];
    const recentDays = days.slice().reverse();

    return (
        <AppLayout topbar={<PageHeader title="OP / IP / ER Analytics" icon={Activity}
            description="Compare outpatient, inpatient, and emergency activity across branches." />}>
            <main className="flex-1 space-y-4 overflow-y-auto p-4 sm:p-6">
                <PageDateBar from={from} to={to} onRange={setPageRange}
                    onResetRange={hasPageRange ? resetPageRange : undefined}
                    onRefresh={enabled ? refetch : undefined} isRefreshing={isFetching} />

                {isError && <p role="alert" className="workspace-panel p-3 text-sm text-[var(--color-danger)]">
                    Analytics could not be loaded. Use Refresh to try again.
                </p>}

                {isLoading && <Section title="Daily comparison"><ChartSkeleton height={300} /></Section>}

                {!enabled && <Section title="Daily comparison"><EmptyState title="Select a valid date range" /></Section>}

                {data && (
                    <>
                        <div className="grid gap-3 sm:grid-cols-3">
                            {settings.map(({ key, label, icon }) => (
                                <KpiCard key={key} label={label} icon={icon}
                                    value={number.format(data.totals[key].volume)}
                                    detail={`${rupees.format(data.totals[key].revenue)} net billed revenue`} />
                            ))}
                        </div>

                        <Section title="Daily comparison" icon={Activity}>
                            {days.length === 0 ? <EmptyState title="No OP, IP, or ER records for the selected branches and dates" /> : (
                                <>
                                    <div role="group" aria-label="Daily comparison metric" className="mb-3 flex flex-wrap gap-1">
                                        {metrics.map(({ key, label }) => (
                                            <button key={key} type="button" aria-pressed={metric === key}
                                                className="workspace-control" onClick={() => setMetric(key)}>{label}</button>
                                        ))}
                                    </div>
                                    <p className="mb-3 text-sm text-[var(--color-text-secondary)]">
                                        {revenue
                                            ? 'Net revenue by billing date includes signed refunds and excludes pharmacy.'
                                            : 'OP visits are counted per branch and billing day. IP admissions and ER visits are counted by admission date.'}
                                    </p>
                                    <EChart height={300} option={{
                                        useUTC: true,
                                        legend: { top: 0, data: settings.map(({ key }) => key), textStyle: { color: '#64748b' } },
                                        grid: { top: 40, right: 16, bottom: 28, left: 12, containLabel: true },
                                        tooltip: {
                                            ...tooltipCount(),
                                            valueFormatter: value => formatter.format(value),
                                        },
                                        xAxis: {
                                            type: 'time',
                                            axisLabel: axisLabel({ formatter: value => chartDate.format(value) }),
                                        },
                                        yAxis: {
                                            type: 'value',
                                            minInterval: revenue ? 0.01 : 1,
                                            axisLabel: axisLabel({ formatter: value => (revenue ? shortRupees : number).format(value) }),
                                        },
                                        series: settings.map(({ key, color }) => ({
                                            name: key,
                                            type: 'bar',
                                            barMaxWidth: 30,
                                            itemStyle: { color },
                                            encode: { x: 0, y: 1, tooltip: [1] },
                                            data: days.map(row => [Date.parse(row.day), row[key][metric]]),
                                        })),
                                    }} />
                                </>
                            )}
                        </Section>

                        {recentDays.length > 0 && (
                            <Section title={revenue ? 'Daily net billed revenue' : 'Daily patient volume'} compact>
                                <PaginatedRows key={`${branch.join(',')}:${from}:${to}`} rows={recentDays} defaultPageSize={10}>
                                    {rows => (
                                        <div className="report-table" tabIndex={0} role="region" aria-label="Daily OP, IP, and ER breakdown">
                                            <table className="w-full">
                                                <thead>
                                                    <tr>
                                                        <th scope="col" className="px-3 py-2 text-left">Date</th>
                                                        {settings.map(({ key, label }) => (
                                                            <th scope="col" key={key} className="whitespace-nowrap px-3 py-2 text-right">
                                                                {revenue ? key : label}
                                                            </th>
                                                        ))}
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {rows.map(row => (
                                                        <tr key={row.day}>
                                                            <th scope="row" className="whitespace-nowrap px-3 py-2 text-left">{formatDisplayDate(row.day)}</th>
                                                            {settings.map(({ key }) => (
                                                                <td key={key} className="px-3 py-2 text-right tabular-nums">
                                                                    {formatter.format(row[key][metric])}
                                                                </td>
                                                            ))}
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </PaginatedRows>
                            </Section>
                        )}
                    </>
                )}
            </main>
        </AppLayout>
    );
}
