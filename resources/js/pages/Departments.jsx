import { PageHeader } from '../components/ui/PageHeader';
import { PageComparison } from '../components/dashboard/PageComparison';
import { useMemo } from 'react';
import { useSelector } from 'react-redux';
import { Navigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { createColumnHelper } from '@tanstack/react-table';
import EChart from '../components/ui/EChart';
import DataTable from '../components/ui/DataTable';
import { Building2, TrendingUp, Users } from 'lucide-react';
import { AppLayout } from '../components/layout/AppLayout';
import { Section } from '../components/ui/Section';
import { KpiCard } from '../components/ui/KpiCard';
import { PageDateBar } from '../components/ui/PageDateBar';
import { usePageRange } from '../hooks/usePageRange';
import { selectToken } from '../store/authSlice';
import { selectAdvancedFilterParams, selectBranch } from '../store/reportSlice';
import { analyticsApi } from '../services/api';
import { TableSkeleton, ChartSkeleton } from '../components/ui/Skeleton';
import { EmptyState } from '../components/ui/EmptyState';
import { CHART_PALETTE } from '../constants';
import { fmtL } from '../utils/formatters';


const colHelper = createColumnHelper();

const TABLE_COLS = [
    colHelper.display({
        id: 'rank', header: '#',
        cell: info => <span className="text-slate-400 tabular-nums">{info.row.index + 1}</span>,
        enableSorting: false,
        meta: { className: 'w-8 text-center' },
    }),
    colHelper.accessor('treating_department', {
        header: 'Department',
        cell: info => <span className="font-600 text-slate-800">{info.getValue() || '—'}</span>,
        meta: { className: 'min-w-[160px]' },
    }),
    colHelper.accessor('revenue', {
        header: 'Revenue',
        cell: info => <span className="font-700 text-blue-700 tabular-nums">{fmtL(info.getValue())}</span>,
        meta: { align: 'right' },
    }),
    colHelper.accessor('revenue_share', {
        header: 'Share %',
        cell: info => (
            <div className="flex items-center gap-2 justify-end">
                <div className="w-16 h-1.5 rounded-full bg-slate-100 overflow-hidden">
                    <div className="h-full rounded-full bg-blue-500" style={{ width: `${Math.min(100, parseFloat(info.getValue() || 0))}%` }} />
                </div>
                <span className="text-[12px] tabular-nums text-slate-600 w-10 text-right">{info.getValue()}%</span>
            </div>
        ),
        meta: { align: 'right', className: 'w-36' },
    }),
    colHelper.accessor('patients', {
        header: 'Patients',
        cell: info => Number(info.getValue() ?? 0).toLocaleString('en-IN'),
        meta: { align: 'right' },
    }),
    colHelper.accessor('transactions', {
        header: 'Transactions',
        cell: info => Number(info.getValue() ?? 0).toLocaleString('en-IN'),
        meta: { align: 'right' },
    }),
    colHelper.accessor('ip_admissions', {
        header: 'IP Adm.',
        cell: info => info.getValue() ?? '—',
        meta: { align: 'right' },
    }),
    colHelper.accessor('avg_revenue', {
        header: 'Avg/Patient',
        cell: info => info.getValue() ? fmtL(info.getValue()) : '—',
        meta: { align: 'right' },
    }),
];

export default function Departments() {
    const token  = useSelector(selectToken);
    const branch = useSelector(selectBranch);
    const filters = useSelector(selectAdvancedFilterParams);

    const { from, to, setPageRange, resetPageRange, hasPageRange } = usePageRange();

    const enabled = !!(branch && from && to);

    const deptQ = useQuery({
        queryKey: ['deptRevenue', branch, from, to, filters],
        queryFn:  () => analyticsApi.deptRevenue({ branch, from, to, ...filters }).then(r => r.data),
        enabled,
    });
    const admQ = useQuery({
        queryKey: ['admissions', branch, from, to, filters],
        queryFn:  () => analyticsApi.admissions({ branch, from, to, ...filters }).then(r => r.data),
        enabled,
    });

    if (!token) return <Navigate to="/login" replace />;

    const rawDepts   = deptQ.data?.success ? (deptQ.data.data ?? []) : [];
    const ipByDept   = admQ.data?.success  ? (admQ.data.data?.by_dept ?? []) : [];
    const ipMap      = Object.fromEntries(ipByDept.map(d => [d.department, Number(d.count)]));
    const totalRev   = rawDepts.reduce((s, d) => s + parseFloat(d.revenue || 0), 0);

    const depts = useMemo(() => rawDepts.map(d => ({
        ...d,
        revenue:       parseFloat(d.revenue || 0),
        patients:      parseInt(d.patients || 0),
        transactions:  parseInt(d.transactions || 0),
        ip_admissions: ipMap[d.treating_department] ?? 0,
        revenue_share: totalRev > 0 ? ((parseFloat(d.revenue || 0) / totalRev) * 100).toFixed(1) : '0.0',
        avg_revenue:   parseInt(d.patients || 0) > 0
            ? parseFloat(d.revenue || 0) / parseInt(d.patients || 0)
            : null,
    })), [rawDepts, ipMap, totalRev]);

    const top10 = depts.slice(0, 10).map(d => ({
        name:    (d.treating_department || '').substring(0, 22),
        revenue: d.revenue / 100000,
    }));

    const isLoading  = deptQ.isLoading;


    return (
        <AppLayout topbar={<PageHeader title="Department Analytics" icon={Building2} description="Compare department revenue, admissions and patient activity." />}>
            <main className="flex-1 overflow-y-auto p-4 space-y-4">

                {/* Date range selector */}
                <PageDateBar
                    from={from} to={to}
                    onRange={setPageRange}
                    onResetRange={hasPageRange ? resetPageRange : undefined}
                    onRefresh={() => { deptQ.refetch(); admQ.refetch(); }}
                    isRefreshing={deptQ.isFetching || admQ.isFetching}
                />
                <PageComparison module="departments" branch={branch} to={to} filters={filters} />

                {/* KPI cards */}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <KpiCard label="Net revenue" icon={TrendingUp} value={deptQ.data?.success ? fmtL(totalRev) : '—'} />
                    <KpiCard label="Departments with billing" icon={Building2}
                        value={deptQ.data?.success ? depts.filter(({ treating_department }) => treating_department !== 'Unassigned').length : '—'} />
                    <KpiCard label="IP admissions" icon={Users} value={admQ.data?.data?.total?.toLocaleString('en-IN')} />
                </div>

                {/* Chart */}
                <Section title="Top Departments by Revenue" icon={TrendingUp}>
                    {isLoading ? <ChartSkeleton /> : top10.length === 0 ? (
                        <EmptyState icon={Building2} title="No department data" description="Upload bill items CSV to see department analytics." />
                    ) : (
                        <EChart height={260} option={{
                            grid: { top: 8, right: 80, bottom: 8, left: 8, containLabel: true },
                            tooltip: { trigger: 'axis', valueFormatter: v => `₹${Number(v).toFixed(2)}L`, backgroundColor: '#fff', borderColor: '#e2e8f0', borderWidth: 1, textStyle: { fontSize: 11 }, extraCssText: 'border-radius:10px' },
                            xAxis: { type: 'value', axisLabel: { fontSize: 10, color: '#94a3b8', formatter: v => `₹${v}L` }, axisLine: { show: false }, axisTick: { show: false }, splitLine: { lineStyle: { color: '#f1f5f9' } } },
                            yAxis: { type: 'category', data: top10.map(d => d.name), axisLabel: { fontSize: 10, color: '#64748b' }, axisLine: { show: false }, axisTick: { show: false } },
                            series: [{
                                type: 'bar', barMaxWidth: 20,
                                label: { show: true, position: 'right', formatter: p => `₹${Number(p.value).toFixed(1)}L`, fontSize: 9, color: '#64748b' },
                                data: top10.map((d, i) => ({
                                    value: d.revenue.toFixed(2),
                                    itemStyle: { color: CHART_PALETTE[i % CHART_PALETTE.length], borderRadius: [0, 4, 4, 0] },
                                })),
                            }],
                        }} />
                    )}
                </Section>

                <Section title="IP Admissions by Department" icon={Users}>
                    {admQ.isLoading ? <ChartSkeleton /> : ipByDept.length === 0 ? (
                        <EmptyState title="No admission data" description="Upload IP admissions CSV." />
                    ) : (
                        <EChart height={220} option={{
                            grid: { top: 4, right: 60, bottom: 4, left: 4, containLabel: true },
                            tooltip: { trigger: 'axis', backgroundColor: '#fff', borderColor: '#e2e8f0', borderWidth: 1, textStyle: { fontSize: 11 }, extraCssText: 'border-radius:10px' },
                            xAxis: { type: 'value', axisLabel: { fontSize: 9, color: '#94a3b8' }, axisLine: { show: false }, axisTick: { show: false }, splitLine: { lineStyle: { color: '#f1f5f9' } } },
                            yAxis: { type: 'category', data: ipByDept.slice(0, 8).map(d => (d.department || '').substring(0, 18)), axisLabel: { fontSize: 9, color: '#64748b' }, axisLine: { show: false }, axisTick: { show: false } },
                            series: [{
                                type: 'bar', barMaxWidth: 16,
                                label: { show: true, position: 'right', fontSize: 9, color: '#64748b' },
                                data: ipByDept.slice(0, 8).map((d, i) => ({
                                    value: d.count,
                                    itemStyle: { color: CHART_PALETTE[(i + 2) % CHART_PALETTE.length], borderRadius: [0, 4, 4, 0] },
                                })),
                            }],
                        }} />
                    )}
                </Section>

                {/* Table */}
                <Section title="Department Summary Table" icon={Building2}>
                    {isLoading ? <TableSkeleton rows={10} cols={7} /> : depts.length === 0 ? (
                        <EmptyState icon={Building2} title="No departments found" description="Upload bill items CSV to see department data." />
                    ) : (
                        <DataTable data={depts} columns={TABLE_COLS} pageSize={20} searchable emptyText="No departments match your search." />
                    )}
                </Section>
            </main>
        </AppLayout>
    );
}
