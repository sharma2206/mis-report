import { useQueries } from '@tanstack/react-query';
import { GitCompare, RefreshCw, TrendingUp } from 'lucide-react';
import { useSelector } from 'react-redux';
import { Navigate } from 'react-router-dom';
import { AppLayout } from '../components/layout/AppLayout';
import EChart, { axisLabel, gridDefault, tooltipRupee } from '../components/ui/EChart';
import { EmptyState } from '../components/ui/EmptyState';
import { PageHeader } from '../components/ui/PageHeader';
import { Section } from '../components/ui/Section';
import { ChartSkeleton } from '../components/ui/Skeleton';
import { useBranches } from '../hooks/useBranches';
import { analyticsApi } from '../services/api';
import { selectToken } from '../store/authSlice';
import { selectAdvancedFilterParams, selectBranch, selectGlobalFrom, selectGlobalTo } from '../store/reportSlice';
import { fmtL, fmtPct } from '../utils/formatters';

const count = (value) => Number(value).toLocaleString('en-IN');
const columns = [
    ['total_revenue', 'Net revenue', fmtL],
    ['net_collection', 'Collections', fmtL],
    ['op_count', 'OP visits', count],
    ['ip_count', 'IP admissions', count],
    ['er_count', 'ER visits', count],
    ['surgery_count', 'Surgeries', count],
    ['bed_occupancy_pct', 'Bed occupancy on report day', fmtPct],
];

export default function BranchComparison() {
    const token = useSelector(selectToken);
    const selected = useSelector(selectBranch);
    const from = useSelector(selectGlobalFrom);
    const to = useSelector(selectGlobalTo);
    const filters = useSelector(selectAdvancedFilterParams);
    const { branches } = useBranches();
    const visible = branches.filter(({ key }) => !selected.length || selected.includes('all') || selected.includes(key));
    const queries = useQueries({
        queries: visible.map(({ key }) => ({
            queryKey: ['branch-compare', key, from, to, filters],
            queryFn: () => analyticsApi.kpi(key, to, { from, to, ...filters }).then((response) => response.data?.data),
            enabled: Boolean(token && from && to),
        })),
    });

    if (!token) return <Navigate to="/login" replace />;

    const loading = queries.some(({ isLoading }) => isLoading);
    const fetching = queries.some(({ isFetching }) => isFetching);
    const failed = queries.some(({ isError }) => isError);
    const rows = visible.map((branch, index) => ({ ...branch, metrics: queries[index].data }));
    const revenue = rows.filter(({ metrics }) => metrics?.total_revenue != null);

    return (
        <AppLayout topbar={<PageHeader title="Branch Comparison" icon={GitCompare}
            description="Compare financial performance, patient activity and capacity for the same dates."
            actions={rows.length > 0 && (
                <button type="button" className="workspace-control" disabled={fetching} onClick={() => queries.forEach((query) => query.refetch())}>
                    <RefreshCw className="size-4" aria-hidden="true" /> {fetching ? 'Refreshing…' : 'Refresh'}
                </button>
            )} />}>
            <main className="space-y-4 p-4 sm:p-6">
                {failed && <p role="alert" className="workspace-panel p-3 text-sm text-[var(--color-danger)]">Some branch data could not be loaded. Use Refresh to retry.</p>}
                <Section title="Net revenue by branch" icon={TrendingUp}>
                    {loading ? <ChartSkeleton /> : revenue.length < 2 ? (
                        <EmptyState title="Revenue comparison needs two branches" description="Select at least two branches with revenue data." />
                    ) : (
                        <EChart height={230} option={{
                            grid: gridDefault(),
                            tooltip: tooltipRupee(),
                            xAxis: { type: 'category', data: revenue.map(({ label }) => label), axisLabel: axisLabel() },
                            yAxis: { type: 'value', axisLabel: axisLabel({ formatter: (value) => fmtL(value) }) },
                            series: [{ type: 'bar', name: 'Net revenue', barMaxWidth: 56,
                                data: revenue.map(({ metrics }) => Number(metrics.total_revenue)),
                                itemStyle: { color: '#2563eb', borderRadius: [5, 5, 0, 0] } }],
                        }} />
                    )}
                </Section>
                <Section title="Branch scorecard" icon={GitCompare}>
                    {loading ? <ChartSkeleton height={120} /> : rows.length ? (
                        <div className="report-table" tabIndex={0} role="region" aria-label="Branch scorecard">
                            <table className="w-full">
                                <thead>
                                    <tr>
                                        <th scope="col" className="px-3 py-2 text-left">Branch</th>
                                        {columns.map(([key, label]) => <th key={key} scope="col" className="min-w-28 px-3 py-2 text-right">{label}</th>)}
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map(({ key, label, metrics }) => (
                                        <tr key={key}>
                                            <th scope="row" className="whitespace-nowrap px-3 py-3 text-left font-semibold">{label}</th>
                                            {columns.map(([field, , format]) => (
                                                <td key={field} className="px-3 py-3 text-right tabular-nums">{metrics?.[field] == null ? '—' : format(metrics[field])}</td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : <EmptyState title="No branches available" />}
                </Section>
            </main>
        </AppLayout>
    );
}
