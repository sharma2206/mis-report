import { useQuery } from '@tanstack/react-query';
import { BarChart3, CreditCard, DollarSign, TrendingUp, Wallet } from 'lucide-react';
import { useSelector } from 'react-redux';
import { AppLayout } from '../components/layout/AppLayout';
import EChart, { axisLabel, gridDefault, tooltipRupee } from '../components/ui/EChart';
import { EmptyState } from '../components/ui/EmptyState';
import { KpiCard } from '../components/ui/KpiCard';
import { PageHeader } from '../components/ui/PageHeader';
import { PageComparison } from '../components/dashboard/PageComparison';
import { Section } from '../components/ui/Section';
import { ChartSkeleton, Skeleton } from '../components/ui/Skeleton';
import { PaginatedRows } from '../components/ui/TablePagination';
import { analyticsApi } from '../services/api';
import { selectBranch, selectGlobalFrom, selectGlobalTo } from '../store/reportSlice';
import { formatDisplayDate } from '../utils/dateHelpers';
import { fmtL, fmtPct } from '../utils/formatters';

const COLORS = ['#2563eb', '#7c3aed', '#059669', '#d97706', '#dc2626', '#0891b2', '#9333ea', '#ea580c'];
const KPI_GRID = 'grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4';
const fmtRupee = new Intl.NumberFormat('en-IN', {
    style: 'currency',
    currency: 'INR',
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
}).format;
const COLLECTION_TOOLTIP = { ...tooltipRupee(), valueFormatter: fmtRupee };
const AMOUNT_AXIS = axisLabel({
    formatter: value => Math.abs(value) >= 100000 ? fmtL(value) : fmtRupee(value),
});

const summaryMetrics = [
    { label: 'Total Collection', icon: Wallet },
    { label: 'Cash Collection', icon: DollarSign, mode: /^cash(?: payment)?$/ },
    {
        label: 'Digital Payments',
        icon: CreditCard,
        mode: /^(?:upi|online|online payment|digital|digital payment|card|pos|credit card|debit card|google pay|phone pay|phonepe|paytm|neft|rtgs|imps|net banking|razorpay|pine lab)$/,
    },
    { label: 'Insurance / TPA', icon: TrendingUp, mode: /^(?:insurance|tpa|insurance\s*\/\s*tpa|tpa\s*\/\s*insurance)$/ },
];

function totalForMode(rows, pattern) {
    return rows.reduce((total, { mode, amount }) => {
        const label = mode.trim().toLowerCase().replace(/[_-]+/g, ' ').replace(/\s+/g, ' ');
        return pattern.test(label) ? total + Number(amount) : total;
    }, 0);
}

function DailyTrend({ rows }) {
    const singleDay = rows.length === 1;

    return (
        <EChart height={245} option={{
            useUTC: true,
            grid: gridDefault({ left: 8 }),
            tooltip: {
                ...COLLECTION_TOOLTIP,
                renderMode: 'richText',
                formatter: ([point]) => {
                    if (!point) return '';
                    const [day, amount] = singleDay ? [rows[0].day, point.value] : point.value;
                    return `${formatDisplayDate(day)}\nCollection: ${fmtRupee(amount)}`;
                },
            },
            xAxis: singleDay ? {
                type: 'category',
                data: [formatDisplayDate(rows[0].day)],
                axisLabel: axisLabel(),
            } : {
                type: 'time',
                minInterval: 86400000,
                axisLabel: { ...axisLabel(), formatter: '{dd} {MMM}' },
            },
            yAxis: { type: 'value', axisLabel: AMOUNT_AXIS },
            series: [{
                name: 'Collection',
                type: 'line',
                data: singleDay
                    ? [Number(rows[0].amount)]
                    : rows.map(({ day, amount }) => [day, Number(amount)]),
                showSymbol: singleDay,
                symbolSize: 8,
                itemStyle: { color: COLORS[0] },
                lineStyle: { width: 2 },
                areaStyle: { opacity: 0.1 },
            }],
        }} />
    );
}

function CollectionTable({ rows, label, field, total, colors }) {
    const table = visibleRows => (
        <div className="report-table" tabIndex={0} role="region" aria-label={label}>
            <table className="w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" className="px-3 py-2 text-left">{label}</th>
                        <th scope="col" className="px-3 py-2 text-right">Amount</th>
                        <th scope="col" className="px-3 py-2 text-right">Net share</th>
                    </tr>
                </thead>
                <tbody>
                    {visibleRows.map(({ name, amount, color }) => (
                        <tr key={name}>
                            <th scope="row" className="px-3 py-2 text-left font-medium">
                                <span className="flex items-center gap-2">
                                    {color && <span aria-hidden="true" className="size-2 shrink-0 rounded-full" style={{ backgroundColor: color }} />}
                                    {name}
                                </span>
                            </th>
                            <td className="whitespace-nowrap px-3 py-2 text-right tabular-nums">{fmtRupee(amount)}</td>
                            <td className="whitespace-nowrap px-3 py-2 text-right tabular-nums">{total ? fmtPct(amount / total * 100) : '—'}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
    const entries = rows.map((row, index) => ({
        name: row[field],
        amount: Number(row.amount),
        color: colors?.[index % colors.length],
    }));

    return entries.length > 10
        ? <PaginatedRows rows={entries} defaultPageSize={10}>{table}</PaginatedRows>
        : table(entries);
}

function PaymentModes({ rows, total }) {
    const showPie = total > 0 && rows.every(({ amount }) => Number(amount) >= 0);

    return (
        <>
            {showPie && (
                <EChart height={200} option={{
                    color: COLORS,
                    tooltip: { ...COLLECTION_TOOLTIP, trigger: 'item' },
                    series: [{
                        type: 'pie',
                        radius: ['45%', '73%'],
                        data: rows.map(({ mode, amount }) => ({ name: mode, value: Number(amount) })),
                        label: { show: false },
                    }],
                }} />
            )}
            <CollectionTable rows={rows} label="Payment mode" field="mode" total={total} colors={showPie ? COLORS : undefined} />
            {rows.some(({ mode }) => mode.includes(',')) && (
                <p className="mt-3 text-xs text-[var(--color-muted)]">
                    Receipts with combined payment modes are listed together. The cash, digital and insurance cards show single-mode totals.
                </p>
            )}
        </>
    );
}

export default function PaymentAnalytics() {
    const branch = useSelector(selectBranch);
    const from = useSelector(selectGlobalFrom);
    const to = useSelector(selectGlobalTo);

    const { data, isLoading, isError, isFetching, refetch } = useQuery({
        queryKey: ['pay-collection', branch, from, to],
        queryFn: async () => {
            const { data: result } = await analyticsApi.collection({ branch, from, to });
            if (!result?.success || !result.data) throw new Error('Could not load cashier collections.');
            return result.data;
        },
        enabled: Boolean(from && to),
    });

    const modes = data?.payment_modes ?? [];
    const patientTypes = data?.by_patient_type ?? [];
    const categories = data?.by_category ?? [];
    const daily = data?.daily_trend ?? [];
    const total = Number(data?.total_collection ?? 0);

    return (
        <AppLayout topbar={
            <PageHeader title="Payment Analytics" icon={CreditCard} description="Track collections by date, payment mode and patient type." />
        }>
            <main className="space-y-4 p-4 sm:p-6" aria-busy={isFetching}>
                <PageComparison module="payments" branch={branch} to={to} />
                {isError && (
                    <div className="workspace-panel flex flex-wrap items-center justify-between gap-3 p-4">
                        <p role="alert" className="text-sm text-[var(--color-danger)]">Payment analytics could not be loaded.</p>
                        <button type="button" className="workspace-control" disabled={isFetching} onClick={() => refetch()}>Retry</button>
                    </div>
                )}

                {isLoading ? (
                    <>
                        <div className={KPI_GRID}>
                            {summaryMetrics.map(({ label }) => <Skeleton key={label} className="h-28" />)}
                        </div>
                        <Section title="Daily Collection Trend" icon={TrendingUp}><ChartSkeleton height={245} /></Section>
                    </>
                ) : data && (
                    daily.length === 0 ? (
                        <Section title="Collections" icon={Wallet}>
                            <EmptyState title="No collection data" description="No cashier collections were found for the selected branches and dates." />
                        </Section>
                    ) : (
                        <>
                            <div className={KPI_GRID}>
                                {summaryMetrics.map(({ label, icon, mode }) => (
                                    <KpiCard key={label} label={label} icon={icon}
                                        value={fmtRupee(mode ? totalForMode(modes, mode) : total)} />
                                ))}
                            </div>

                            <Section title="Daily Collection Trend" icon={TrendingUp}>
                                <DailyTrend rows={daily} />
                            </Section>

                            <div className="grid grid-cols-1 items-start gap-4 xl:grid-cols-2">
                                <Section title="Payment Mode Split" icon={CreditCard}>
                                    <PaymentModes rows={modes} total={total} />
                                </Section>

                                <Section title="Collection by Patient Type" icon={BarChart3}>
                                    <EChart height={220} option={{
                                        grid: gridDefault({ left: 8, top: 22 }),
                                        tooltip: COLLECTION_TOOLTIP,
                                        xAxis: { type: 'category', data: patientTypes.map(row => row.patient_type), axisLabel: axisLabel({ overflow: 'truncate', width: 90 }) },
                                        yAxis: { type: 'value', axisLabel: AMOUNT_AXIS },
                                        series: [{
                                            name: 'Collection',
                                            type: 'bar',
                                            barMaxWidth: 44,
                                            data: patientTypes.map(row => Number(row.amount)),
                                            itemStyle: { color: COLORS[0] },
                                        }],
                                    }} />
                                    <CollectionTable rows={patientTypes} label="Patient type" field="patient_type" total={total} />
                                </Section>
                            </div>

                            <Section title="Transaction Category Breakdown" icon={Wallet}>
                                <CollectionTable rows={categories} label="Transaction category" field="category" total={total} />
                            </Section>
                        </>
                    )
                )}
            </main>
        </AppLayout>
    );
}
