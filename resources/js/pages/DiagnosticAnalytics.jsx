import { useQuery } from '@tanstack/react-query';
import { useSelector } from 'react-redux';
import { Link } from 'react-router-dom';
import { Activity, CheckCircle2, Clock, Users, XCircle, FlaskConical, ScanLine, BarChart3 } from 'lucide-react';
import { AppLayout } from '../components/layout/AppLayout';
import { PageHeader } from '../components/ui/PageHeader';
import { PageComparison } from '../components/dashboard/PageComparison';
import { PageDateBar } from '../components/ui/PageDateBar';
import { KpiCard } from '../components/ui/KpiCard';
import { Section } from '../components/ui/Section';
import { EmptyState } from '../components/ui/EmptyState';
import EChart from '../components/ui/EChart';
import DataTable from '../components/ui/DataTable';
import { usePageRange } from '../hooks/usePageRange';
import { selectBranch } from '../store/reportSlice';
import { diagnosticAnalyticsApi } from '../services/api';
import { CHART_PALETTE } from '../constants';

const serviceColumns = [
    { accessorKey: 'label', header: 'Service' },
    { accessorKey: 'count', header: 'Order lines' },
    { accessorKey: 'completed', header: 'Completed' },
    { accessorKey: 'tat_count', header: 'Verified timings' },
    { accessorKey: 'avg_tat', header: 'Avg verification TAT (min)', cell: ({ getValue }) => getValue() ?? '—' },
];

const timingColumns = [
    { accessorKey: 'label', header: 'Workflow interval' },
    { accessorKey: 'count', header: 'Timed order lines' },
    { accessorKey: 'average', header: 'Average minutes', cell: ({ getValue }) => getValue() ?? '—' },
];

function Distribution({ title, rows = [] }) {
    const items = rows.slice(0, 12).reverse();
    return <Section title={title} icon={BarChart3}>
        {items.length ? <EChart height={280} option={{
            color: CHART_PALETTE,
            tooltip: { trigger: 'axis' },
            grid: { left: 10, right: 40, top: 10, bottom: 10, containLabel: true },
            xAxis: { type: 'value', minInterval: 1 },
            yAxis: { type: 'category', data: items.map(row => row.label), axisLabel: { width: 150, overflow: 'truncate' } },
            series: [{ type: 'bar', data: items.map(row => row.count), barMaxWidth: 22, label: { show: true, position: 'right' } }],
        }} /> : <EmptyState title="No records" description="No data for this period." />}
    </Section>;
}

export default function DiagnosticAnalytics({ type }) {
    const lab = type === 'lab';
    const title = lab ? 'Laboratory Analytics' : 'Radiology Analytics';
    const Icon = lab ? FlaskConical : ScanLine;
    const branch = useSelector(selectBranch);
    const range = usePageRange();
    const { from, to } = range;
    const params = { branch: branch.join(','), from, to };
    const query = useQuery({
        queryKey: ['diagnosticAnalytics', type, params],
        queryFn: () => diagnosticAnalyticsApi.overview(type, params).then(response => response.data.data),
        enabled: !!from && !!to && branch.length > 0,
    });
    const data = query.data;
    const kpis = data?.kpis;
    const cards = [
        ['Order lines', kpis?.total, Icon],
        ['Unique patients', kpis?.patients, Users],
        ['Completed', kpis?.completed, CheckCircle2],
        ['In progress', kpis?.in_progress, Activity],
        ['Pending', kpis?.pending, Clock],
        ['Cancelled', kpis?.cancelled, XCircle],
        ['Outsourced', kpis?.outsourced, Activity],
        ['Avg verification TAT', kpis?.avg_tat == null ? null : kpis.avg_tat + ' min', Clock, kpis ? kpis.tat_count + ' timed lines' : null],
        [lab ? 'Avg acknowledgement to result' : 'Avg acknowledgement to scan out', kpis?.avg_processing == null ? null : kpis.avg_processing + ' min', Clock, kpis ? kpis.processing_count + ' timed lines' : null],
    ];
    const sections = [
        ['Status', 'status'], ['Workflow stage', 'stage'], [lab ? 'Lab sub-departments' : 'Imaging modalities', 'sub_department'],
        ['Patient type', 'patient_type'], ['Gender', 'gender'], ['Payer group', 'payer_group'],
        ['Ordering department', 'ordering_department'], ['Ordering doctors', 'doctor'],
        ['Booking source', 'booking_source'],
        [lab ? 'Sample type' : 'Machine', lab ? 'sample_type' : 'machine_name'],
        [lab ? 'Collection mode' : 'Room', lab ? 'collection_mode' : 'room_name'],
    ];
    return <AppLayout topbar={<PageHeader title={title} icon={Icon}
        description="Review order volume, completion, service demand and turnaround times." />}>
        <main className="space-y-4 p-4 sm:p-6">
            <PageDateBar from={from} to={to} onRange={range.setPageRange}
                onResetRange={range.hasPageRange ? range.resetPageRange : undefined}
                onRefresh={() => query.refetch()} isRefreshing={query.isFetching} />
            <PageComparison module={type} branch={branch} to={to} />
            {query.isError ? <EmptyState title="Unable to load analytics" description={query.error?.response?.data?.message || 'Refresh to try again.'} />
                : query.isLoading ? <div role="status" className="workspace-panel p-6">Loading analytics…</div>
                    : !kpis?.total ? <Section title="Order activity">
                        <EmptyState title="No order data for the selected period" description="Choose a different date range or upload an order detail CSV in Import Center." />
                        <Link className="workspace-control mx-auto mt-3 w-fit" to="/import">Import Center</Link>
                    </Section> : <>
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
                            {cards.map(([label, value, icon, detail]) => <KpiCard key={label} label={label} value={value} icon={icon} detail={detail} />)}
                        </div>
                        <Section title="Daily order activity" icon={Activity}>
                            <EChart height={280} option={{
                                color: CHART_PALETTE, tooltip: { trigger: 'axis' }, legend: { bottom: 0 },
                                grid: { left: 15, right: 20, top: 15, bottom: 45, containLabel: true },
                                xAxis: { type: 'category', data: data.trend.map(row => row.date) },
                                yAxis: { type: 'value', minInterval: 1 },
                                series: [
                                    { name: 'Order lines', type: 'bar', data: data.trend.map(row => Number(row.count)) },
                                    { name: 'Completed', type: 'line', data: data.trend.map(row => Number(row.completed)) },
                                ],
                            }} />
                        </Section>
                        <Section title="Service performance" icon={Icon}>
                            <DataTable data={data.services} columns={serviceColumns} />
                        </Section>
                        <Section title="Workflow turnaround times" icon={Clock}>
                            <DataTable data={data.timings} columns={timingColumns} searchable={false} />
                        </Section>
                        <div className="grid gap-4 lg:grid-cols-2">
                            {sections.map(([label, key]) => <Distribution key={key} title={label} rows={data.groups[key]} />)}
                        </div>
                    </>}
        </main>
    </AppLayout>;
}
