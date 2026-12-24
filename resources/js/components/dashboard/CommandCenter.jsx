import { ArrowRight, BedDouble, ChartNoAxesCombined, HeartPulse, TrendingUp, Users, Wallet } from 'lucide-react';
import { Link } from 'react-router-dom';
import { usePermissions } from '../../hooks/usePermissions';
import { fmtL, fmtPct } from '../../utils/formatters';
import { ChartCard } from '../ui/ChartCard';
import { RevenueTrendChart } from '../ui/DashboardCharts';
import { KpiCard } from '../ui/KpiCard';

const count = (value) => value == null ? null : Number(value).toLocaleString('en-IN');

const reports = [
    { to: '/financial', label: 'Financial reports', detail: 'Billing, collections and payer mix', permission: 'financial.view' },
    { to: '/operational', label: 'Operations center', detail: 'Capacity, patient flow and theatre activity', permission: 'operational.view' },
    { to: '/business-review', label: 'Business review', detail: 'Targets, variances and management actions', permission: 'brm_report.view' },
    { to: '/branch-comparison', label: 'Branch comparison', detail: 'Compare hospitals over the same period', permission: 'dashboard.drill_down' },
];

export const CommandCenter = ({ kpi, trend, loading, isTrendLoading, onDrilldown }) => {
    const { can } = usePermissions();
    const visibleReports = reports.filter(({ permission }) => can(permission));
    const cards = [
        { key: 'bills', label: 'Net revenue', value: fmtL(kpi?.total_revenue ?? null), icon: TrendingUp },
        { key: 'collections', label: 'Collections', value: fmtL(kpi?.net_collection ?? null), icon: Wallet },
        { label: 'Bed occupancy', value: fmtPct(kpi?.bed_occupancy_pct ?? null), icon: BedDouble,
            detail: kpi?.bed_occupancy == null ? 'Report day' : kpi.bed_occupancy_pct == null
                ? `${count(kpi.bed_occupancy)} beds occupied on report day`
                : `${count(kpi.bed_occupancy)} of ${count(kpi.bed_count)} beds on report day` },
        { label: 'OP visits', value: count(kpi?.op_count), icon: Users },
        { key: 'admissions', label: 'IP admissions', value: count(kpi?.ip_count), icon: BedDouble },
        { label: 'ER visits', value: count(kpi?.er_count), icon: HeartPulse },
    ];

    return (
        <div className="space-y-5">
            <section aria-label="Key performance indicators" className="grid grid-cols-2 gap-3 lg:grid-cols-3 2xl:grid-cols-6">
                {cards.map(({ key, ...card }) => (
                    <KpiCard
                        key={card.label}
                        {...card}
                        value={loading ? '—' : card.value}
                        onClick={key && onDrilldown ? () => onDrilldown(key, card.label) : undefined}
                    />
                ))}
            </section>
            <div className={visibleReports.length ? 'grid gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(16rem,1fr)]' : undefined}>
                <ChartCard title="Daily net revenue" icon={TrendingUp} description="Net billing after refunds">
                    <RevenueTrendChart data={trend} isLoading={isTrendLoading} />
                </ChartCard>
                {visibleReports.length > 0 && (
                    <ChartCard title="Explore reports" icon={ChartNoAxesCombined}>
                        <div className="divide-y divide-[var(--color-border)]">
                            {visibleReports.map(({ to, label, detail }) => (
                                <Link key={to} to={to} className="group flex min-h-14 items-center justify-between gap-3 rounded px-1.5 py-2 text-[var(--color-text)] no-underline hover:bg-[var(--color-hover-bg)] focus-ring">
                                    <span>
                                        <span className="block text-sm font-semibold">{label}</span>
                                        <span className="block text-xs text-[var(--color-muted)]">{detail}</span>
                                    </span>
                                    <ArrowRight className="size-4 shrink-0 text-[var(--color-primary)]" aria-hidden="true" />
                                </Link>
                            ))}
                        </div>
                    </ChartCard>
                )}
            </div>
        </div>
    );
};
