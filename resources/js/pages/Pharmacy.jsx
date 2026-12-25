import { PageHeader } from '../components/ui/PageHeader';
import { PageComparison } from '../components/dashboard/PageComparison';
import { useMemo } from 'react';
import { useSelector } from 'react-redux';
import { Navigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { createColumnHelper } from '@tanstack/react-table';
import EChart from '../components/ui/EChart';
import DataTable from '../components/ui/DataTable';
import { Pill, TrendingUp, Users, Receipt, CreditCard } from 'lucide-react';
import { AppLayout } from '../components/layout/AppLayout';
import { Section } from '../components/ui/Section';
import { PageDateBar } from '../components/ui/PageDateBar';
import { usePageRange } from '../hooks/usePageRange';
import { selectToken } from '../store/authSlice';
import { selectAdvancedFilterParams, selectBranch } from '../store/reportSlice';
import { analyticsApi } from '../services/api';
import { TableSkeleton } from '../components/ui/Skeleton';
import { EmptyState } from '../components/ui/EmptyState';
import { CHART_PALETTE } from '../constants';
import { fmtL } from '../utils/formatters';
import { KpiCard } from '../components/ui/KpiCard';

const colHelper = createColumnHelper();

const ITEM_COLS = [
    colHelper.display({ id: 'rank', header: '#', cell: i => <span className="text-slate-400">{i.row.index + 1}</span>, enableSorting: false, meta: { className: 'w-8 text-center' } }),
    colHelper.accessor('service_item_name', { header: 'Item', cell: i => <span className="font-600 text-slate-800">{i.getValue() || '—'}</span>, meta: { className: 'min-w-[160px]' } }),
    colHelper.accessor('revenue',      { header: 'Revenue',    cell: i => <span className="font-700 text-blue-700 tabular-nums">{fmtL(i.getValue())}</span>, meta: { align: 'right' } }),
    colHelper.accessor('revenue_share',{ header: 'Share %',    cell: i => (
        <div className="flex items-center gap-2 justify-end">
            <div className="w-14 h-1.5 rounded-full bg-slate-100 overflow-hidden">
                <div className="h-full rounded-full bg-green-500" style={{ width: `${Math.min(100, parseFloat(i.getValue() || 0))}%` }} />
            </div>
            <span className="text-[11px] tabular-nums text-slate-600 w-9 text-right">{i.getValue()}%</span>
        </div>
    ), meta: { align: 'right', className: 'w-32' } }),
    colHelper.accessor('quantity',     { header: 'Qty',        cell: i => Number(i.getValue() ?? 0).toLocaleString('en-IN'), meta: { align: 'right' } }),
    colHelper.accessor('transactions', { header: 'Txns',       cell: i => Number(i.getValue() ?? 0).toLocaleString('en-IN'), meta: { align: 'right' } }),
];

export default function Pharmacy() {
    const token  = useSelector(selectToken);
    const branch = useSelector(selectBranch);
    const filters = useSelector(selectAdvancedFilterParams);

    const { from, to, setPageRange, resetPageRange, hasPageRange } = usePageRange();

    const serviceCategories = filters['service_categories[]'];
    const pharmacySelected = !serviceCategories?.length
        || serviceCategories.some((category) => category.toLowerCase() === 'pharmacy');
    const pharmacyFilters = { ...filters, 'service_categories[]': ['Pharmacy'] };
    const enabled = !!(branch && from && to) && pharmacySelected;

    const { data: svcQ, isLoading, refetch, isFetching } = useQuery({
        queryKey: ['serviceRevenue', branch, from, to, pharmacyFilters],
        queryFn:  () => analyticsApi.serviceRevenue({ branch, from, to, ...pharmacyFilters }).then(r => r.data),
        enabled,
    });

    if (!token) return <Navigate to="/login" replace />;

    const svcData    = pharmacySelected && svcQ?.success ? (svcQ.data ?? {}) : {};

    const allItems      = svcData.top_items ?? [];
    const byPayerType   = svcData.by_payer_type ?? [];
    const byDept        = svcData.by_department ?? [];
    const byPatientType = svcData.by_patient_type ?? [];

    const pharmRevenue   = svcData.total_revenue ?? 0;
    const totalDiscount  = svcData.total_discount ?? 0;
    const pharmTxns      = svcData.total_transactions ?? 0;

    // Enrich items with revenue share
    const items = useMemo(() => {
        return allItems.map(d => ({
            ...d,
            revenue:       parseFloat(d.revenue || 0),
            quantity:      parseInt(d.qty ?? 0),
            transactions:  parseInt(d.transactions || 0),
            revenue_share: pharmRevenue > 0 ? ((parseFloat(d.revenue || 0) / pharmRevenue) * 100).toFixed(1) : '0.0',
        }));
    }, [allItems, pharmRevenue]);


    const kpis = [
        { label: 'Pharmacy net revenue', value: fmtL(pharmRevenue), icon: TrendingUp },
        { label: 'Transactions', value: Number(pharmTxns).toLocaleString('en-IN'), icon: Receipt },
        { label: 'Billing discounts', value: fmtL(totalDiscount), icon: CreditCard },
    ];

    return (
        <AppLayout topbar={<PageHeader title="Pharmacy Analytics" icon={Pill} description="Review pharmacy revenue, item performance and payer mix." />}>
            <main className="flex-1 overflow-y-auto p-4 space-y-4">

                {/* Date range filter */}
                <PageDateBar
                    from={from} to={to}
                    onRange={setPageRange}
                    onResetRange={hasPageRange ? resetPageRange : undefined}
                    onRefresh={enabled ? refetch : undefined}
                    isRefreshing={isFetching}
                />
                <PageComparison module="pharmacy" branch={branch} to={to} filters={pharmacyFilters} disabled={!pharmacySelected} />

                {/* KPI cards */}
                <div className="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    {kpis.map((card) => <KpiCard key={card.label} {...card} value={isLoading ? '—' : card.value} />)}
                </div>

                {/* Pies */}
                {!isLoading && (byPayerType.length > 0 || byPatientType.length > 0) && (
                    <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        {byPayerType.length > 0 && (
                            <Section title="By Payer Type" icon={Users}>
                                <EChart height={200} option={{
                                    tooltip: { trigger: 'item', formatter: p => `${p.name}: ${fmtL(p.value)} (${p.percent}%)`, backgroundColor: '#fff', borderColor: '#e2e8f0', borderWidth: 1, textStyle: { fontSize: 11 }, extraCssText: 'border-radius:10px' },
                                    legend: { bottom: 0, textStyle: { fontSize: 10 }, itemWidth: 10, itemHeight: 10 },
                                    series: [{
                                        type: 'pie', radius: ['36%', '62%'], center: ['50%', '42%'],
                                        data: byPayerType.map((d, i) => ({
                                            name: d.payer_type || 'Unknown',
                                            value: parseFloat(d.revenue || 0),
                                            itemStyle: { color: CHART_PALETTE[i % CHART_PALETTE.length] },
                                        })),
                                        label: { show: false },
                                    }],
                                }} />
                            </Section>
                        )}
                        {byPatientType.length > 0 && (
                            <Section title="IP vs OP Revenue" icon={Users}>
                                <EChart height={200} option={{
                                    tooltip: { trigger: 'item', formatter: p => `${p.name}: ${fmtL(p.value)} (${p.percent}%)`, backgroundColor: '#fff', borderColor: '#e2e8f0', borderWidth: 1, textStyle: { fontSize: 11 }, extraCssText: 'border-radius:10px' },
                                    legend: { bottom: 0, textStyle: { fontSize: 10 }, itemWidth: 10, itemHeight: 10 },
                                    series: [{
                                        type: 'pie', radius: ['36%', '62%'], center: ['50%', '42%'],
                                        data: byPatientType.map((d, i) => ({
                                            name: d.patient_type || 'Unknown',
                                            value: parseFloat(d.revenue || 0),
                                            itemStyle: { color: CHART_PALETTE[(i + 4) % CHART_PALETTE.length] },
                                        })),
                                        label: { show: false },
                                    }],
                                }} />
                            </Section>
                        )}
                    </div>
                )}

                {/* Revenue by department */}
                {!isLoading && byDept.length > 0 && (
                    <Section title="Revenue by Department" icon={TrendingUp}>
                        <EChart height={220} option={{
                            grid: { top: 4, right: 80, bottom: 4, left: 4, containLabel: true },
                            tooltip: { trigger: 'axis', valueFormatter: v => fmtL(v), backgroundColor: '#fff', borderColor: '#e2e8f0', borderWidth: 1, textStyle: { fontSize: 11 }, extraCssText: 'border-radius:10px' },
                            xAxis: { type: 'value', axisLabel: { fontSize: 9, color: '#94a3b8', formatter: v => `₹${(v/100000).toFixed(1)}L` }, axisLine: { show: false }, axisTick: { show: false }, splitLine: { lineStyle: { color: '#f1f5f9' } } },
                            yAxis: { type: 'category', data: byDept.slice(0, 10).map(d => (d.department || '').substring(0, 18)), axisLabel: { fontSize: 9, color: '#64748b' }, axisLine: { show: false }, axisTick: { show: false } },
                            series: [{ type: 'bar', barMaxWidth: 16, label: { show: true, position: 'right', formatter: p => fmtL(p.value), fontSize: 9, color: '#64748b' }, data: byDept.slice(0, 10).map((d, i) => ({ value: parseFloat(d.revenue || 0), itemStyle: { color: CHART_PALETTE[(i + 5) % CHART_PALETTE.length], borderRadius: [0, 4, 4, 0] } })) }],
                        }} />
                    </Section>
                )}

                {/* Items table */}
                <Section title="Item-wise Revenue Table" icon={Pill}>
                    {isLoading ? <TableSkeleton rows={10} cols={6} /> : items.length === 0 ? (
                        <EmptyState icon={Pill} title="No pharmacy data" description="Upload service revenue CSV to see item analytics." />
                    ) : (
                        <DataTable data={items} columns={ITEM_COLS} pageSize={25} searchable emptyText="No items match your search." />
                    )}
                </Section>
            </main>
        </AppLayout>
    );
}
