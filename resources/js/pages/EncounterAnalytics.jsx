import { useQuery } from '@tanstack/react-query';
import { Activity, BedDouble, HeartPulse, Stethoscope } from 'lucide-react';
import { useCallback, useState } from 'react';
import { useSelector } from 'react-redux';
import { useSearchParams } from 'react-router-dom';
import { AppLayout } from '../components/layout/AppLayout';
import { DashboardDrilldown } from '../components/dashboard/DashboardDrilldown';
import DataTable from '../components/ui/DataTable';
import EChart, { axisLabel, tooltipCount } from '../components/ui/EChart';
import { EmptyState } from '../components/ui/EmptyState';
import { KpiCard } from '../components/ui/KpiCard';
import { PageDateBar } from '../components/ui/PageDateBar';
import { PageComparison } from '../components/dashboard/PageComparison';
import { PageHeader } from '../components/ui/PageHeader';
import { Section } from '../components/ui/Section';
import { ChartSkeleton } from '../components/ui/Skeleton';
import { PaginatedRows } from '../components/ui/TablePagination';
import { usePageRange } from '../hooks/usePageRange';
import { usePermissions } from '../hooks/usePermissions';
import { analyticsApi } from '../services/api';
import { selectBranch } from '../store/reportSlice';
import { formatDisplayDate } from '../utils/dateHelpers';

const careSettings = [
    {
        id: 'op', key: 'OP', label: 'OP Analytics', icon: Stethoscope, color: '#2563eb',
        volumeLabel: 'OP visits', volumeRecords: 'op-visits',
        note: 'OP visits are counted per branch and billing day.',
        details: 'The first matching bill item supplies the details for each visit, branch, and billing day.',
    },
    {
        id: 'ip', key: 'IP', label: 'IP Analytics', icon: BedDouble, color: '#7c3aed',
        volumeLabel: 'IP admissions', volumeRecords: 'admissions',
        note: 'Admissions use admission date. Discharges use discharge date.',
        details: 'Admissions by admission date for the selected branches.',
    },
    {
        id: 'er', key: 'ER', label: 'ER Analytics', icon: HeartPulse, color: '#0f766e',
        volumeLabel: 'ER visits', volumeRecords: 'er-visits',
        note: 'ER visits are counted by admission date.',
        details: 'ER visits by admission date for the selected branches.',
    },
];

const metrics = [
    { key: 'volume', label: 'Patient volume' },
    { key: 'revenue', label: 'Net billed revenue' },
];
const number = new Intl.NumberFormat('en-IN');
const rupees = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', minimumFractionDigits: 0 });
const shortRupees = new Intl.NumberFormat('en-IN', { notation: 'compact', style: 'currency', currency: 'INR' });
const chartDate = new Intl.DateTimeFormat('en-IN', { day: 'numeric', month: 'short', timeZone: 'UTC' });

const breakdownDimensions = {
    departments: 'Department',
    doctors: 'Clinician',
    payer_types: 'Payer type',
    wards: 'Ward',
    admission_types: 'Admission type',
    discharge_types: 'Discharge type',
    statuses: 'Visit status',
    services: 'Billed service type',
};

function EncounterBreakdown({ data, care }) {
    const [dimension, setDimension] = useState('departments');
    const rows = data.groups[dimension] ?? [];
    const serviceBreakdown = dimension === 'services';
    const countLabel = serviceBreakdown ? 'Bill items' : dimension === 'discharge_types' ? 'Discharges'
        : care.id === 'ip' ? 'Admissions' : 'Visits';
    const columns = [
        { accessorKey: 'category', header: breakdownDimensions[dimension], cell: ({ getValue }) => getValue() ?? 'Unrecorded' },
        { accessorKey: 'records', header: countLabel, cell: ({ getValue }) => number.format(getValue()), meta: { align: 'right' } },
        ...(serviceBreakdown ? [{
            accessorKey: 'revenue', header: 'Net billed revenue',
            cell: ({ getValue }) => rupees.format(getValue()), meta: { align: 'right' },
        }] : []),
    ];

    return (
        <Section title={`${care.key} breakdowns`} icon={care.icon} compact>
            <div role="group" aria-label="Breakdown dimension" className="mb-3 flex flex-wrap gap-1">
                {Object.entries(breakdownDimensions).filter(([key]) => key in data.groups).map(([key, label]) => (
                    <button key={key} type="button" className="workspace-control" aria-pressed={dimension === key}
                        onClick={() => setDimension(key)}>{label}</button>
                ))}
            </div>
            {care.id === 'op' && !serviceBreakdown && (
                <p className="mb-2 text-xs text-[var(--color-text-secondary)]">
                    Each visit is assigned to the group on its first matching bill item.
                </p>
            )}
            {rows.length === data.group_limit && (
                <p className="mb-2 text-xs text-[var(--color-text-secondary)]">
                    Showing the top {data.group_limit} groups by {serviceBreakdown ? 'net billed revenue' : countLabel.toLowerCase()}.
                </p>
            )}
            <DataTable key={dimension} columns={columns} data={rows} pageSize={10} searchable={false}
                emptyText="No records for this breakdown in the selected range." />
        </Section>
    );
}

export default function EncounterAnalytics() {
    const branch = useSelector(selectBranch);
    const [searchParams, setSearchParams] = useSearchParams();
    const { from, to, setPageRange, resetPageRange, hasPageRange } = usePageRange();
    const [metric, setMetric] = useState('volume');
    const [selection, setSelection] = useState(null);
    const { can } = usePermissions();
    const canDrillDown = can('dashboard.drill_down');
    const branches = branch.length ? branch : 'all';
    const closeDetails = useCallback(() => setSelection(null), []);
    const care = careSettings.find(({ id }) => id === searchParams.get('tab')) ?? careSettings[0];

    const selectCare = (id) => {
        if (id === care.id) return;
        closeDetails();
        const params = new URLSearchParams(searchParams);
        params.set('tab', id);
        setSearchParams(params);
    };

    const enabled = Boolean(from && to && from <= to);
    const { data, isLoading, isFetching, isError, refetch } = useQuery({
        queryKey: ['encounter-analytics', branch, from, to],
        queryFn: async () => {
            const response = await analyticsApi.encounters({ branch: branches, from, to });
            return response.data.data;
        },
        enabled,
    });
    const breakdowns = useQuery({
        queryKey: ['encounter-breakdowns', care.id, branch, from, to],
        queryFn: async () => {
            const response = await analyticsApi.encounterBreakdowns(care.id, { branch: branches, from, to });
            return response.data.data;
        },
        enabled,
    });

    const revenue = metric === 'revenue';
    const formatter = revenue ? rupees : number;
    const days = data?.daily ?? [];
    const recentDays = days.slice().reverse();
    const volume = {
        label: care.volumeLabel, type: care.volumeRecords, color: care.color, description: care.details,
        total: data?.totals[care.key].volume, value: row => row[care.key].volume,
    };
    const billing = {
        label: 'Net billed revenue', type: `${care.id}-revenue`, color: care.color,
        description: 'Bill items by billing date, including signed refunds. Pharmacy is excluded.',
        total: data?.totals[care.key].revenue, value: row => row[care.key].revenue,
    };
    const discharges = {
        label: 'IP discharges', type: 'discharges', color: '#a16207',
        description: 'Records by discharge date for the selected branches.',
        total: data?.ip_discharges, value: row => row.ip_discharges,
    };
    const volumeMetrics = care.id === 'ip' ? [volume, discharges] : [volume];
    const dailyMetrics = revenue ? [billing] : volumeMetrics;
    const detailsLabel = item => item.type === billing.type ? `${care.key} net billed revenue` : item.label;
    const openDetails = (item, day) => setSelection({
        label: detailsLabel(item),
        type: item.type, description: item.description, encounter: true, day, tab: care.id,
    });

    return (
        <AppLayout topbar={<PageHeader title="Patient Encounters" icon={Activity}
            description="Review patient activity and net billed revenue by care setting." />}>
            <main className="flex-1 space-y-4 overflow-y-auto p-4 sm:p-6">
                <PageDateBar from={from} to={to} onRange={setPageRange}
                    onResetRange={hasPageRange ? resetPageRange : undefined}
                    onRefresh={enabled ? () => Promise.all([refetch(), breakdowns.refetch()]) : undefined}
                    isRefreshing={isFetching || breakdowns.isFetching} />
                <PageComparison module="encounters" branch={branch} to={to} />

                <nav aria-label="Analytics sections" className="workspace-panel sticky top-0 z-10">
                    <div className="flex gap-2 overflow-x-auto p-2">
                        {careSettings.map(({ id, label, icon: Icon }) => (
                            <button key={id} type="button" aria-pressed={care.id === id}
                                onClick={() => selectCare(id)} className="workspace-control shrink-0 whitespace-nowrap">
                                <Icon className="size-3.5" aria-hidden="true" />
                                {label}
                            </button>
                        ))}
                    </div>
                </nav>

                {isError && <p role="alert" className="workspace-panel p-3 text-sm text-[var(--color-danger)]">
                    Analytics could not be loaded. Use Refresh to try again.
                </p>}

                {isLoading && <Section title={`${care.key} daily trends`}><ChartSkeleton height={300} /></Section>}

                {!enabled && <Section title={`${care.key} daily trends`}><EmptyState title="Select a valid date range" /></Section>}

                {data && (
                    <>
                        <div className={care.id === 'ip' ? 'grid gap-3 sm:grid-cols-2 lg:grid-cols-4'
                            : care.id === 'er' ? 'grid gap-3 sm:grid-cols-3' : 'grid gap-3 sm:grid-cols-2'}>
                            {[...volumeMetrics, billing].map(item => (
                                <KpiCard key={item.type} label={item.label} icon={care.icon}
                                    value={(item === billing ? rupees : number).format(item.total)}
                                    onClick={canDrillDown ? () => openDetails(item) : undefined} />
                            ))}
                            {care.id === 'ip' && breakdowns.data && (
                                <KpiCard label="Average length of stay" icon={care.icon}
                                    value={breakdowns.data.indicators.average_los === null ? '—' : `${number.format(breakdowns.data.indicators.average_los)} days`}
                                    detail={`${number.format(breakdowns.data.indicators.los_records)} discharges with recorded stay length`} />
                            )}
                            {care.id === 'er' && breakdowns.data && (
                                <KpiCard label="Recorded short stays" icon={care.icon}
                                    value={number.format(breakdowns.data.indicators.short_stays)} />
                            )}
                        </div>

                        <Section title={`${care.key} daily trends`} icon={care.icon}>
                            {days.length === 0 ? <EmptyState title="No OP, IP, or ER records for the selected branches and dates" /> : (
                                <>
                                    <div role="group" aria-label="Daily comparison metric" className="mb-3 flex flex-wrap gap-1">
                                        {metrics.map(({ key, label }) => (
                                            <button key={key} type="button" aria-pressed={metric === key}
                                                className="workspace-control" onClick={() => setMetric(key)}>{label}</button>
                                        ))}
                                    </div>
                                    <p className="mb-3 text-sm text-[var(--color-text-secondary)]">
                                        {revenue ? billing.description : care.note}
                                    </p>
                                    <EChart height={300} option={{
                                        useUTC: true,
                                        legend: { top: 0, data: dailyMetrics.map(({ label }) => label), textStyle: { color: '#64748b' } },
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
                                        series: dailyMetrics.map(({ label, color, value }) => ({
                                            name: label,
                                            type: 'bar',
                                            barMaxWidth: 30,
                                            itemStyle: { color },
                                            encode: { x: 0, y: 1, tooltip: [1] },
                                            data: days.map(row => [Date.parse(row.day), value(row)]),
                                        })),
                                    }} />
                                </>
                            )}
                        </Section>

                        {breakdowns.isLoading && (
                            <Section title={`${care.key} breakdowns`}><ChartSkeleton height={180} /></Section>
                        )}
                        {breakdowns.isError && <p role="alert" className="workspace-panel p-3 text-sm text-[var(--color-danger)]">
                            Breakdowns could not be loaded. Use Refresh to try again.
                        </p>}
                        {breakdowns.data && <EncounterBreakdown key={care.id} care={care} data={breakdowns.data} />}

                        {recentDays.length > 0 && (
                            <Section title={revenue ? 'Daily net billed revenue' : 'Daily patient volume'} compact>
                                <PaginatedRows key={`${care.id}:${branch.join(',')}:${from}:${to}`} rows={recentDays} defaultPageSize={10}>
                                    {rows => (
                                        <div className="report-table" tabIndex={0} role="region" aria-label={`Daily ${care.key} breakdown`}>
                                            <table className="w-full">
                                                <thead>
                                                    <tr>
                                                        <th scope="col" className="px-3 py-2 text-left">Date</th>
                                                        {dailyMetrics.map(({ type, label }) => (
                                                            <th scope="col" key={type} className="whitespace-nowrap px-3 py-2 text-right">
                                                                {label}
                                                            </th>
                                                        ))}
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {rows.map(row => (
                                                        <tr key={row.day}>
                                                            <th scope="row" className="whitespace-nowrap px-3 py-2 text-left">{formatDisplayDate(row.day)}</th>
                                                            {dailyMetrics.map(item => (
                                                                <td key={item.type} className="px-3 py-2 text-right tabular-nums">
                                                                    {canDrillDown ? (
                                                                        <button type="button" className="rounded-sm underline underline-offset-2"
                                                                            aria-label={`View ${detailsLabel(item)} for ${formatDisplayDate(row.day)}`}
                                                                            onClick={() => openDetails(item, row.day)}>
                                                                            {formatter.format(item.value(row))}
                                                                        </button>
                                                                    ) : formatter.format(item.value(row))}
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
            <DashboardDrilldown selection={canDrillDown && selection?.tab === care.id ? selection : null} onClose={closeDetails}
                params={{ branch: branches, from: selection?.day ?? from, to: selection?.day ?? to }} />
        </AppLayout>
    );
}
