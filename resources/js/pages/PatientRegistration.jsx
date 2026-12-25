import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { useSelector } from 'react-redux';
import { Link } from 'react-router-dom';
import { Activity, BarChart3, Clock, MapPin, Megaphone, UserPlus, Users, Wallet, CheckCircle2 } from 'lucide-react';
import { AppLayout } from '../components/layout/AppLayout';
import { PageHeader } from '../components/ui/PageHeader';
import { PageComparison } from '../components/dashboard/PageComparison';
import { PageDateBar } from '../components/ui/PageDateBar';
import { KpiCard } from '../components/ui/KpiCard';
import { Section } from '../components/ui/Section';
import { EmptyState } from '../components/ui/EmptyState';
import DataTable from '../components/ui/DataTable';
import EChart from '../components/ui/EChart';
import { usePageRange } from '../hooks/usePageRange';
import { selectBranch } from '../store/reportSlice';
import { registrationAnalyticsApi } from '../services/api';
import { CHART_PALETTE } from '../constants';

const TABS = [
    ['overview', 'Overview', BarChart3], ['demographics', 'Demographics', Users],
    ['geography', 'Geography', MapPin], ['marketing', 'Marketing & Referrals', Megaphone],
    ['staff', 'Registration Staff', Clock], ['conversion', 'Conversion & Revenue', Wallet],
];
const fmt = value => value == null ? '—' : Number(value).toLocaleString('en-IN');
const money = value => value == null ? '—' : Number(value).toLocaleString('en-IN', { style: 'currency', currency: 'INR' });
const percent = value => value == null ? '—' : fmt(value) + '%';
const breakdownColumns = [
    { accessorKey: 'label', header: 'Category' },
    { accessorKey: 'count', header: 'Registrations', cell: ({ getValue }) => fmt(getValue()) },
];
const revenueColumns = [
    { accessorKey: 'label', header: 'Lead source' },
    { accessorKey: 'patients', header: 'Billed patients', cell: ({ getValue }) => fmt(getValue()) },
    { accessorKey: 'revenue', header: 'Net revenue', cell: ({ getValue }) => money(getValue()) },
];

function Distribution({ title, rows = [], pie = false }) {
    const items = rows.slice(0, 12);
    return <Section title={title} icon={BarChart3}>
        {items.length ? <EChart height={280} option={pie ? {
            color: CHART_PALETTE,
            tooltip: { trigger: 'item', formatter: '{b}: {c} ({d}%)' },
            series: [{ type: 'pie', radius: ['40%', '68%'], data: items.map(row => ({ name: row.label, value: row.count })) }],
        } : {
            color: CHART_PALETTE, tooltip: { trigger: 'axis' },
            grid: { left: 10, right: 35, top: 10, bottom: 10, containLabel: true },
            xAxis: { type: 'value', minInterval: 1 },
            yAxis: { type: 'category', inverse: true, data: items.map(row => row.label), axisLabel: { width: 160, overflow: 'truncate' } },
            series: [{ type: 'bar', data: items.map(row => row.count), barMaxWidth: 22, label: { show: true, position: 'right' } }],
        }} /> : <EmptyState title="No data" />}
    </Section>;
}

function Breakdown({ title, rows }) {
    return <Section title={title}><DataTable data={rows} columns={breakdownColumns} /></Section>;
}

function Overview({ data }) {
    const k = data.kpis;
    const cards = [
        ['Unique patient registrations', fmt(k.total), UserPlus],
        ['Daily average', fmt(k.daily_average), Activity],
        ['Active records', fmt(k.active), CheckCircle2],
        ['Deactivated records', fmt(k.deactivated), Users],
        ['Registration fee applicable', fmt(k.fee_yes), Wallet, percent(k.fee_rate) + ' of known fee flags'],
        ['Registration fee marked No', fmt(k.fee_no), Wallet],
        ['Peak day', fmt(k.peak_day?.count), Activity, k.peak_day?.date],
        ['Peak hour', fmt(k.peak_hour?.count), Clock, String(k.peak_hour?.hour ?? 0).padStart(2, '0') + ':00'],
    ];
    return <>
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
            {cards.map(([label, value, icon, detail]) => <KpiCard key={label} label={label} value={value} icon={icon} detail={detail} />)}
        </div>
        <Section title="Daily registration trend" icon={Activity}>
            <EChart height={280} option={{
                color: CHART_PALETTE, tooltip: { trigger: 'axis' },
                grid: { left: 15, right: 20, top: 15, bottom: 20, containLabel: true },
                xAxis: { type: 'category', data: data.trend.map(row => row.date) },
                yAxis: { type: 'value', minInterval: 1 },
                series: [{ type: 'bar', data: data.trend.map(row => row.count) }],
            }} />
        </Section>
        <div className="grid gap-4 lg:grid-cols-2">
            <Distribution title="Registration type" rows={data.groups.registration_type} pie />
            <Distribution title="Payer type" rows={data.groups.payer_type} pie />
        </div>
    </>;
}

function Staff({ data }) {
    const k = data.kpis;
    const days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    return <>
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-3">
            <KpiCard label="Registration staff" value={fmt(k.staff)} icon={Users} />
            <KpiCard label="Registrations per staff member" value={k.staff ? fmt(Math.round(k.total / k.staff * 10) / 10) : '—'} icon={Activity} />
            <KpiCard label="Peak registration hour" value={String(k.peak_hour?.hour ?? 0).padStart(2, '0') + ':00'} detail={fmt(k.peak_hour?.count) + ' registrations'} icon={Clock} />
        </div>
        <Section title="Registration workload by hour" icon={Clock}>
            <EChart height={260} option={{
                color: CHART_PALETTE, tooltip: { trigger: 'axis' },
                grid: { left: 10, right: 15, top: 15, bottom: 10, containLabel: true },
                xAxis: { type: 'category', data: data.hourly.map(row => String(row.hour).padStart(2, '0') + ':00') },
                yAxis: { type: 'value', minInterval: 1 },
                series: [{ type: 'bar', data: data.hourly.map(row => row.count) }],
            }} />
        </Section>
        <Section title="Weekday and hour workload">
            <EChart height={300} option={{
                tooltip: { formatter: p => days[p.value[1]] + ' ' + p.value[0] + ':00 — ' + p.value[2] + ' registrations' },
                grid: { top: 10, bottom: 55, left: 45, right: 15 },
                xAxis: { type: 'category', data: Array.from({ length: 24 }, (_, i) => i + ':00') },
                yAxis: { type: 'category', data: days },
                visualMap: { min: 0, max: Math.max(1, ...data.heatmap.map(r => Number(r.count))), orient: 'horizontal', left: 'center', bottom: 0, inRange: { color: ['#e0f2fe', '#0369a1'] } },
                series: [{ type: 'heatmap', data: data.heatmap.map(r => [Number(r.hour), Number(r.weekday), Number(r.count)]) }],
            }} />
        </Section>
        <div className="grid gap-4 lg:grid-cols-2">
            <Breakdown title="Registrar productivity" rows={data.groups.registered_by} />
            <Distribution title="Registration department" rows={data.groups.department} />
            <Distribution title="Registration sub-department" rows={data.groups.sub_department} />
        </div>
    </>;
}

function Conversion({ data }) {
    const c = data.conversion;
    const labels = { op: 'OP patients', ip: 'IP admissions', er: 'ER admissions', surgery: 'Completed surgery patients', lab: 'Lab order patients', radiology: 'Radiology order patients' };
    return <>
        <p className="workspace-panel p-3 text-sm text-[var(--color-muted)]">Matches use UHID and branch, from each patient's registration date through the selected end date. Conversion rates reflect available records within this period.</p>
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-3">
            {Object.entries(c.metrics).map(([key, metric]) => <KpiCard key={key} label={labels[key]} value={fmt(metric.patients)}
                detail={metric.available ? percent(metric.rate) + ' of registered patients' : 'No matching source data for this period'} icon={Users} />)}
            <KpiCard label="Net billed revenue" value={money(c.revenue)} icon={Wallet} />
            <KpiCard label="Revenue per registration" value={money(c.revenue_per_registration)} icon={Wallet} />
            <KpiCard label="Repeat OP patients" value={fmt(c.repeat_op_patients)} detail="At least two distinct OP visit IDs" icon={Activity} />
        </div>
        <Section title="Revenue by registration lead source">
            <DataTable data={c.lead_revenue} columns={revenueColumns} emptyText="No linked billing records for the registration cohort." />
        </Section>
    </>;
}

export default function PatientRegistration() {
    const [tab, setTab] = useState('overview');
    const branch = useSelector(selectBranch);
    const range = usePageRange();
    const { from, to } = range;
    const params = { branch, from, to };
    const query = useQuery({
        queryKey: ['registrationAnalytics', params],
        queryFn: () => registrationAnalyticsApi.overview(params).then(response => response.data.data),
        enabled: !!from && !!to && branch.length > 0,
    });
    const data = query.data;
    const k = data?.kpis;
    const groups = data?.groups;
    return <AppLayout topbar={<PageHeader title="Patient Registration Analytics" icon={UserPlus}
        description="Review patient acquisition, demographics, registration operations and conversion." />}>
        <main className="space-y-4 p-4 sm:p-6">
            <PageDateBar from={from} to={to} onRange={range.setPageRange}
                onResetRange={range.hasPageRange ? range.resetPageRange : undefined}
                onRefresh={() => query.refetch()} isRefreshing={query.isFetching} />
            <PageComparison module="registration" branch={branch} to={to} />
            <div role="tablist" aria-label="Registration analytics" className="flex flex-wrap gap-2 workspace-panel p-2">
                {TABS.map(([key, label, Icon]) => <button key={key} role="tab" type="button" aria-selected={tab === key}
                    className={'workspace-control ' + (tab === key ? 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-950 dark:text-blue-200' : '')}
                    onClick={() => setTab(key)}><Icon className="size-4" />{label}</button>)}
            </div>
            {query.isError ? <EmptyState title="Unable to load registration analytics" description={query.error?.response?.data?.message || 'Refresh to try again.'} />
                : query.isLoading ? <div role="status" className="workspace-panel p-6">Loading registrations…</div>
                    : !k?.total ? <Section title="Registration activity"><EmptyState title="No registrations for the selected period"
                        description="Select a different branch or date range, or upload a Patient Registration CSV."
                        action={<Link className="workspace-control" to="/import">Import Center</Link>} /></Section>
                        : <div role="tabpanel" className="space-y-4">
                            {tab === 'overview' && <Overview data={data} />}
                            {tab === 'demographics' && <>
                                <div className="grid gap-4 lg:grid-cols-2">
                                    <Distribution title="Age groups" rows={groups.age} pie />
                                    <Distribution title="Gender" rows={groups.gender} pie />
                                    <Distribution title="Marital status" rows={groups.marital_status} />
                                    <Distribution title="Nationality" rows={groups.nationality} />
                                </div>
                                <div className="grid grid-cols-2 gap-3 xl:grid-cols-5">
                                    {[['Mobile recorded', k.mobile], ['Email recorded', k.email], ['WhatsApp recorded', k.whatsapp], ['ABHA linked', k.abha_linked], ['Do not disturb', k.dnd]].map(([label, value]) => <KpiCard key={label} label={label} value={fmt(value)} icon={Users} />)}
                                </div>
                            </>}
                            {tab === 'geography' && <>
                                <KpiCard label="Distinct postal codes" value={fmt(k.postal_codes)} icon={MapPin} />
                                <div className="grid gap-4 lg:grid-cols-2">
                                    <Distribution title="Top cities" rows={groups.city} />
                                    <Distribution title="State distribution" rows={groups.state} />
                                    <Distribution title="Country distribution" rows={groups.country} />
                                    <Breakdown title="Postal code catchment" rows={groups.postal_code} />
                                    <Breakdown title="City registrations" rows={groups.city} />
                                </div>
                            </>}
                            {tab === 'marketing' && <>
                                <div className="grid grid-cols-2 gap-3">
                                    <KpiCard label="Self-referred lead source" value={fmt(k.self)} detail={percent(Math.round(k.self / k.total * 1000) / 10)} icon={Megaphone} />
                                    <KpiCard label="All other / unspecified sources" value={fmt(k.total - k.self)} icon={Users} />
                                </div>
                                <div className="grid gap-4 lg:grid-cols-2">
                                    <Distribution title="Lead source" rows={groups.lead_source} />
                                    <Distribution title="Referral type" rows={groups.referral_type} />
                                    <Breakdown title="Lead source names" rows={groups.lead_source_name} />
                                    <Distribution title="Payer type" rows={groups.payer_type} pie />
                                    <Breakdown title="Payer performance" rows={groups.payer_name} />
                                    <Distribution title="Payer groups" rows={groups.payer_group} />
                                </div>
                            </>}
                            {tab === 'staff' && <Staff data={data} />}
                            {tab === 'conversion' && <Conversion data={data} />}
                        </div>}
        </main>
    </AppLayout>;
}
