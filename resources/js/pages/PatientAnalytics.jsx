import { KpiCard } from '../components/ui/KpiCard';
import { PageHeader } from '../components/ui/PageHeader';
import { PageComparison } from '../components/dashboard/PageComparison';
/**
 * PatientAnalytics — Demographics, repeat vs new, retention, age/gender breakdown.
 */
import { useSelector } from 'react-redux';
import { Navigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import EChart from '../components/ui/EChart';
import {
    Users, UserCheck, HeartPulse, BedDouble, Activity,
    TrendingUp, Calendar,
} from 'lucide-react';
import { AppLayout } from '../components/layout/AppLayout';
import { Section } from '../components/ui/Section';
import { PageDateBar } from '../components/ui/PageDateBar';
import { usePageRange } from '../hooks/usePageRange';
import { selectToken } from '../store/authSlice';
import { selectBranch } from '../store/reportSlice';
import { analyticsApi } from '../services/api';
import { ChartSkeleton } from '../components/ui/Skeleton';
import { EmptyState } from '../components/ui/EmptyState';

const PAL = ['#1d4ed8','#7c3aed','#059669','#dc2626','#d97706','#0891b2','#9333ea','#ea580c'];
const fmtCount = v => v == null ? '—' : Number(v).toLocaleString('en-IN');

const TOOLTIP = { backgroundColor: '#fff', borderColor: '#e2e8f0', borderWidth: 1, textStyle: { fontSize: 11 }, extraCssText: 'border-radius:10px' };

export default function PatientAnalytics() {
    const token  = useSelector(selectToken);
    const branch = useSelector(selectBranch);

    const { from, to, setPageRange, resetPageRange, hasPageRange } = usePageRange();

    if (!token) return <Navigate to="/login" replace />;

    const params = { branch, from, to };

    const { data: ipRaw, isLoading: loadIp, refetch: rIp } = useQuery({
        queryKey: ['pat-ip', branch, from, to],
        queryFn:  () => analyticsApi.ipDemographics(params).then(r => r.data),
        enabled:  !!(branch && from && to),
    });

    const { data: opRaw, isLoading: loadOp, refetch: rOp } = useQuery({
        queryKey: ['pat-op', branch, from, to],
        queryFn:  () => analyticsApi.opMetrics(params).then(r => r.data),
        enabled:  !!(branch && from && to),
    });

    const { data: admRaw, isLoading: loadAdm, refetch: rAdm } = useQuery({
        queryKey: ['pat-adm', branch, from, to],
        queryFn:  () => analyticsApi.admissions(params).then(r => r.data),
        enabled:  !!(branch && from && to),
    });

    const ip  = ipRaw?.success  ? ipRaw.data  : null;
    const op  = opRaw?.success  ? opRaw.data  : null;
    const adm = admRaw?.success ? admRaw.data : null;

    const genderDist  = adm?.by_gender      ?? [];
    const ageGroups   = ip?.by_age_group     ?? [];
    const payerDist   = adm?.by_payer_type   ?? [];
    const wardDist    = ip?.by_ward          ?? [];
    const deptDist    = adm?.by_dept         ?? [];
    const sourceDist  = adm?.by_source?.slice(0, 10) ?? [];

    return (
        <AppLayout topbar={<PageHeader title="Patient Analytics" icon={Users} description="Review patient volumes, demographics and visit patterns." />}>
            <main className="flex-1 overflow-y-auto p-4 space-y-4">

                {/* Date range filter */}
                <PageDateBar
                    from={from} to={to}
                    onRange={setPageRange}
                    onResetRange={hasPageRange ? resetPageRange : undefined}
                    onRefresh={() => { rIp(); rOp(); rAdm(); }}
                />
                <PageComparison module="patients" branch={branch} to={to} />

                {/* KPI Row */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <KpiCard label="Total IP Patients"  value={fmtCount(ip?.total)}            detail="Admitted this period"   icon={BedDouble}   />
                    <KpiCard label="Total OP Visits"    value={fmtCount(op?.total_visits)}     detail="Outpatient visits"  icon={Users}       />
                    <KpiCard label="Avg LOS"            value={ip?.avg_los_days != null ? `${ip.avg_los_days}d` : '—'} detail="Avg length of stay" icon={Calendar} />
                    <KpiCard label="MLC Cases"          value={fmtCount(ip?.mlc_count)}        detail="Medico-legal cases"    icon={HeartPulse}  />
                </div>

                <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
                    {/* Gender donut */}
                    <Section title="Gender Distribution" icon={Users}>
                        {loadAdm ? <ChartSkeleton /> : !genderDist.length ? (
                            <EmptyState title="No gender data for the selected period" />
                        ) : (
                            <EChart height={200} option={{
                                tooltip: { trigger: 'item', formatter: '{b}: {c} ({d}%)', ...TOOLTIP },
                                series: [{ type: 'pie', radius: ['42%', '70%'],
                                    data: genderDist.map((r, i) => ({ name: r.gender?.trim() || 'Unknown', value: r.count, itemStyle: { color: PAL[i % PAL.length] } })),
                                    label: { formatter: '{b}\n{d}%', fontSize: 10 },
                                    itemStyle: { borderWidth: 2, borderColor: '#fff' },
                                }],
                            }} />
                        )}
                    </Section>

                    {/* Age group histogram */}
                    <Section title="Age Group Distribution" icon={UserCheck}>
                        {loadIp ? <ChartSkeleton /> : !ageGroups.length ? (
                            <EmptyState title="No age data for the selected period" />
                        ) : (
                            <EChart height={200} option={{
                                grid: { top: 20, right: 8, bottom: 24, left: 8, containLabel: true },
                                tooltip: { trigger: 'axis', ...TOOLTIP },
                                xAxis: { type: 'category', data: ageGroups.map(r => r.label),
                                    axisLabel: { fontSize: 10, color: '#64748b' }, axisLine: { show: false }, axisTick: { show: false } },
                                yAxis: { type: 'value', axisLabel: { fontSize: 9, color: '#94a3b8' }, axisLine: { show: false }, splitLine: { lineStyle: { color: '#f1f5f9' } } },
                                series: [{ type: 'bar', barMaxWidth: 32,
                                    data: ageGroups.map((r, i) => ({ value: r.count, itemStyle: { color: PAL[i % PAL.length], borderRadius: [4, 4, 0, 0] } })),
                                    label: { show: true, position: 'top', fontSize: 9, color: '#64748b' },
                                }],
                            }} />
                        )}
                    </Section>

                    {/* Payer distribution */}
                    <Section title="Payer Type Distribution" icon={Activity}>
                        {loadAdm ? <ChartSkeleton /> : !payerDist.length ? (
                            <EmptyState title="No payer data for the selected period" />
                        ) : (
                            <EChart height={200} option={{
                                tooltip: { trigger: 'item', formatter: '{b}: {c} ({d}%)', ...TOOLTIP },
                                series: [{ type: 'pie', radius: ['42%', '70%'],
                                    data: payerDist.map((r, i) => ({ name: r.payer_type, value: r.count, itemStyle: { color: PAL[i % PAL.length] } })),
                                    label: { formatter: '{b}\n{d}%', fontSize: 10 },
                                    itemStyle: { borderWidth: 2, borderColor: '#fff' },
                                }],
                            }} />
                        )}
                    </Section>
                </div>

                <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    {/* Admissions by department */}
                    <Section title="Admissions by Department" icon={BedDouble}>
                        {loadAdm ? <ChartSkeleton /> : !deptDist.length ? (
                            <EmptyState title="No department data for the selected period" />
                        ) : (
                            <EChart height={Math.max(180, deptDist.length * 26)} option={{
                                grid: { top: 8, right: 70, bottom: 8, left: 8, containLabel: true },
                                tooltip: { trigger: 'axis', ...TOOLTIP },
                                xAxis: { type: 'value', axisLabel: { fontSize: 9, color: '#94a3b8' }, axisLine: { show: false }, axisTick: { show: false }, splitLine: { lineStyle: { color: '#f1f5f9' } } },
                                yAxis: { type: 'category', data: deptDist.map(r => r.department),
                                    axisLabel: { fontSize: 9, color: '#64748b', width: 110, overflow: 'truncate' }, axisLine: { show: false }, axisTick: { show: false } },
                                series: [{ type: 'bar', barMaxWidth: 18,
                                    data: deptDist.map((r, i) => ({ value: r.count, itemStyle: { color: PAL[i % PAL.length], borderRadius: [0, 4, 4, 0] } })),
                                    label: { show: true, position: 'right', fontSize: 9, color: '#64748b' },
                                }],
                            }} />
                        )}
                    </Section>

                    {/* Admission source */}
                    <Section title="Admission Source / Referral" icon={TrendingUp}>
                        {loadAdm ? <ChartSkeleton /> : !sourceDist.length ? (
                            <EmptyState title="No source data for the selected period" />
                        ) : (
                            <EChart height={Math.max(180, sourceDist.length * 26)} option={{
                                grid: { top: 8, right: 60, bottom: 8, left: 8, containLabel: true },
                                tooltip: { trigger: 'axis', ...TOOLTIP },
                                xAxis: { type: 'value', axisLabel: { fontSize: 9, color: '#94a3b8' }, axisLine: { show: false }, splitLine: { lineStyle: { color: '#f1f5f9' } } },
                                yAxis: { type: 'category', data: sourceDist.map(r => r.admission_source),
                                    axisLabel: { fontSize: 9, color: '#64748b' }, axisLine: { show: false }, axisTick: { show: false } },
                                series: [{ type: 'bar', barMaxWidth: 18,
                                    data: sourceDist.map((r, i) => ({ value: r.count, itemStyle: { color: PAL[(3 + i) % PAL.length], borderRadius: [0, 4, 4, 0] } })),
                                    label: { show: true, position: 'right', fontSize: 9, color: '#64748b' },
                                }],
                            }} />
                        )}
                    </Section>
                </div>

                {/* Ward census */}
                {wardDist.length > 0 && (
                    <Section title="Ward Census (Current IP)" icon={BedDouble}>
                        <EChart height={Math.max(160, wardDist.length * 26)} option={{
                            grid: { top: 8, right: 60, bottom: 8, left: 8, containLabel: true },
                            tooltip: { trigger: 'axis', ...TOOLTIP },
                            xAxis: { type: 'value', axisLabel: { fontSize: 9, color: '#94a3b8' }, axisLine: { show: false }, splitLine: { lineStyle: { color: '#f1f5f9' } } },
                            yAxis: { type: 'category', data: wardDist.slice(0, 15).map(r => r.ward),
                                axisLabel: { fontSize: 9, color: '#64748b' }, axisLine: { show: false }, axisTick: { show: false } },
                            series: [{ type: 'bar', barMaxWidth: 18,
                                data: wardDist.slice(0, 15).map((r, i) => ({ value: r.count, itemStyle: { color: PAL[i % PAL.length], borderRadius: [0, 4, 4, 0] } })),
                                label: { show: true, position: 'right', fontSize: 9, color: '#64748b' },
                            }],
                        }} />
                    </Section>
                )}
            </main>
        </AppLayout>
    );
}
