import { useQueries } from '@tanstack/react-query';
import { misApi, analyticsApi } from '../services/api';
import { monthStart } from '../utils/dateHelpers';

const STALE = 1000 * 60 * 15;

/**
 * Fetch only the data used by the selected dashboard section.
 */
export const useDashboard = (branch, date, from = null, activeTab = 'overview', filters = {},
    comparisonYear = Number(date?.slice(0, 4)), previousYear = comparisonYear - 1) => {
    const rangeFrom = from || monthStart(date) || null;
    const base      = !!(branch && date);
    const selectedBranches = Array.isArray(branch) ? branch : (branch || '').split(',');
    const singleBranch = selectedBranches.length === 1 && !!selectedBranches[0] && selectedBranches[0] !== 'all';
    const showMis = singleBranch && activeTab === 'volume';
    const params    = { branch, from: rangeFrom, to: date, ...filters };

    const results = useQueries({
        queries: [
            // ── Always-on: core data needed by overview ─────────────────────
            {
                queryKey: ['mis', branch, date],
                queryFn:  () => misApi.show(branch, date).then(r => r.data),
                enabled:  base && showMis,
                staleTime: STALE,
                retry: 1,
            },
            {
                queryKey: ['kpi', branch, rangeFrom, date, filters],
                queryFn:  () => analyticsApi.kpi(branch, date, { from: rangeFrom, to: date, ...filters }).then(r => r.data),
                enabled:  base && activeTab === 'overview',
                staleTime: STALE,
                retry: 1,
            },
            {
                queryKey: ['dailyTrend', branch, rangeFrom, date, filters],
                queryFn:  () => analyticsApi.dailyTrend(params).then(r => r.data),
                enabled:  base && ['overview', 'revenue'].includes(activeTab),
                staleTime: STALE,
            },
            {
                queryKey: ['payerMix', branch, rangeFrom, date, filters],
                queryFn:  () => analyticsApi.payerMix(params).then(r => r.data),
                enabled:  base && activeTab === 'analytics',
                staleTime: STALE,
            },
            {
                queryKey: ['patientMix', branch, rangeFrom, date, filters],
                queryFn:  () => analyticsApi.patientMix(params).then(r => r.data),
                enabled:  base && activeTab === 'volume',
                staleTime: STALE,
            },
            {
                queryKey: ['serviceRevenue', branch, rangeFrom, date, filters],
                queryFn:  () => analyticsApi.serviceRevenue(params).then(r => r.data),
                enabled:  base && ['revenue', 'service'].includes(activeTab),
                staleTime: STALE,
            },
            {
                queryKey: ['admissions', branch, rangeFrom, date, filters],
                queryFn:  () => analyticsApi.admissions(params).then(r => r.data),
                enabled:  base && activeTab === 'ip',
                staleTime: STALE,
            },
            // ── Tab-specific: only load when that tab is first visited ───────
            {
                queryKey: ['ipDemo', branch, rangeFrom, date, filters],
                queryFn:  () => analyticsApi.ipDemographics(params).then(r => r.data),
                enabled:  base && activeTab === 'ip',
                staleTime: STALE,
            },
            {
                queryKey: ['surgeryDetail', branch, rangeFrom, date, filters],
                queryFn:  () => analyticsApi.surgeryDetail(params).then(r => r.data),
                enabled:  base && activeTab === 'surgery',
                staleTime: STALE,
            },
            {
                queryKey: ['opMetrics', branch, rangeFrom, date, filters],
                queryFn:  () => analyticsApi.opMetrics(params).then(r => r.data),
                enabled:  base && activeTab === 'op',
                staleTime: STALE,
            },
            {
                queryKey: ['collection', branch, rangeFrom, date, filters],
                queryFn:  () => analyticsApi.collection(params).then(r => r.data),
                enabled:  base && activeTab === 'collection',
                staleTime: STALE,
            },
            {
                queryKey: ['doctorPerformance', branch, rangeFrom, date, filters],
                queryFn:  () => analyticsApi.doctorPerformance(params).then(r => r.data),
                enabled:  base && activeTab === 'doctors',
                staleTime: STALE,
            },
            {
                queryKey: ['yearOverYear', branch, comparisonYear, previousYear, filters],
                queryFn: async () => {
                    const [current, previous] = await Promise.all(
                        [comparisonYear, previousYear].map((year) =>
                            analyticsApi.monthlyTrend({ branch, ...filters, year })
                                .then(({ data }) => data.data)
                        )
                    );
                    return { current, previous };
                },
                enabled: base && activeTab === 'year-over-year',
                staleTime: STALE,
            },
        ],
    });

    const [mis, kpi, trend, payer, mix, serviceRev, admissions, ipDemo, surgery, op, collection, doctorPerf, yearOverYear] = results;

    const d = (r) => (r.data?.success ? r.data.data : null);
    const activeResult = {
        overview: kpi,
        revenue: trend,
        volume: showMis ? mis : mix,
        analytics: payer,
        ip: ipDemo,
        surgery,
        op,
        collection,
        service: serviceRev,
        doctors: doctorPerf,
        'year-over-year': yearOverYear,
    }[activeTab];

    return {
        mis:        d(mis),
        kpi:        d(kpi),
        trend:      trend.data?.success ? trend.data.data : [],
        payer:      payer.data?.success      ? payer.data.data      : [],
        mix:        mix.data?.success        ? mix.data.data        : [],
        serviceRev: serviceRev.data?.success ? serviceRev.data.data : null,
        admissions: admissions.data?.success ? admissions.data.data : null,
        ipDemo:     d(ipDemo),
        surgery:    d(surgery),
        op:         d(op),
        collection: d(collection),
        doctorPerf: d(doctorPerf),
        yearOverYear: yearOverYear.data,

        // Per-query loading — lets each tab show its own skeleton independently
        isLoading:     activeResult?.isLoading ?? false,
        isTrendLoading: trend.isLoading,
        isPayerLoading: payer.isLoading,
        isMixLoading:   mix.isLoading,
        isIpLoading:    ipDemo.isLoading,
        isSurgLoading:  surgery.isLoading,
        isOpLoading:    op.isLoading,
        isCollLoading:  collection.isLoading,
        isSvcLoading:   serviceRev.isLoading,
        isDrLoading:    doctorPerf.isLoading,
        isAdmLoading:   admissions.isLoading,
        isAnyLoading:   results.some(r => r.isLoading),

        singleBranch,
        isError:       activeResult?.isError ?? false,
        error:         activeResult?.error,
        dataUpdatedAt: activeResult?.dataUpdatedAt ?? null,
        refetch: () => results.filter(r => r.isEnabled).forEach(r => r.refetch()),
    };
};
