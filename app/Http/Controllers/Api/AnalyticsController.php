<?php

namespace App\Http\Controllers\Api;

use App\DTOs\KpiData;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Resources\KpiResource;
use App\Models\BillItem;
use App\Models\HospitalBranch;
use App\Models\Surgery;
use Illuminate\Support\Facades\DB;
use App\Services\AnalyticsService;
use App\Services\AnalyticsFilterService;
use App\Services\DashboardKpiService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class AnalyticsController extends Controller
{
    public function __construct(
        private DashboardKpiService $kpi,
        private AnalyticsService $analytics,
        private AnalyticsFilterService $filterOptions,
    ) {}

    public function filterOptions(AnalyticsRequest $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->filterOptions->options($request->branches(), $request->user()),
        ]);
    }

    public function kpi(AnalyticsRequest $request, string $branch, string $date): JsonResponse
    {
        $branches = $request->branches();
        $filters  = $request->filters();
        $from     = $request->validated('from', $date);
        $to       = $request->validated('to', $date);

        // Normalize to array if 'all' is passed
        $branchList = $branches === 'all'
            ? HospitalBranch::query()->where('is_active', true)->pluck('key')->all()
            : (array) $branches;

        $totalRevenue = 0;
        $totalPatients = 0;
        $opCount = 0;
        $ipCount = 0;
        $dischargeCount = 0;
        $erCount = 0;
        $discountAmount = 0;
        $netCollection = 0;
        $packageConsumption = 0;
        $pharmacySales = 0;
        $bedOccupancyPct = null;
        $bedOccupancy = 0;
        $bedCount = 0;
        $avgRevenuePerPatient = 0;
        $surgeryCount = 0;
        $majorSurgeries = 0;

        // Preload bed counts for all branches to avoid querying inside the loop
        $bedCounts = HospitalBranch::query()
            ->whereIn('key', $branchList)
            ->where('is_active', true)
            ->pluck('bed_count', 'key')
            ->all();

        // Aggregate surgery counts per branch in one query to avoid repeated queries
        $surgeryStats = Surgery::forBranch($branchList)
            ->whereBetween('surgery_date', [$from, $to])
            ->applyFilters($filters)
            ->select('branch', DB::raw('COUNT(*) as total'), DB::raw("SUM(CASE WHEN surgery_category = 'Major' THEN 1 ELSE 0 END) as major"))
            ->groupBy('branch')
            ->get()
            ->keyBy('branch');

        foreach ($branchList as $bKey) {
            $totalRevenue += (float) $this->kpi->calculateRevenue($bKey, $from, $to, $filters);

            $totalPatients += BillItem::forBranch($bKey)
                ->whereBetween('bill_date', [$from, $to])
                ->applyFilters($filters)->saleStatus()->whereNotNull('uhid')->distinct('uhid')->count('uhid');

            $opCount += (int) $this->kpi->calculateOpCount($bKey, $from, $to, $filters);
            $ipCount += (int) $this->kpi->calculateIpCount($bKey, $from, $to, null, $filters);
            $dischargeCount += (int) $this->kpi->calculateDischarges($bKey, $from, $to, null, $filters);
            $erCount += (int) $this->kpi->calculateErCount($bKey, $from, $to, null, $filters);

            $discountAmount += (float) BillItem::forBranch($bKey)->whereBetween('bill_date', [$from, $to])
                ->applyFilters($filters)->netRevenue()->sum('discount_amount');

            $netCollection      += (float) $this->kpi->calculateCashCollection($bKey, $from, $to, $filters);
            $packageConsumption += (float) $this->kpi->calculatePackageRevenue($bKey, $from, $to, $filters);
            $pharmacySales      += (float) $this->kpi->calculatePharmacyRevenue($bKey, $from, $to, $filters);
            $occupied = $this->kpi->calculateBedsOccupied($bKey, $to, null, $filters);
            $bedOccupancy = $occupied === null || $bedOccupancy === null ? null : $bedOccupancy + $occupied;
            $bedCount += (int) ($bedCounts[$bKey] ?? 0);

            $surgeryRow = $surgeryStats->get($bKey);
            $surgeryCount       += (int) ($surgeryRow->total ?? 0);
            $majorSurgeries     += (int) ($surgeryRow->major ?? 0);
        }

        if ($bedOccupancy !== null && empty($filters['departments'])
            && $bedCount > 0 && count(array_filter($bedCounts, fn ($beds) => $beds > 0)) === count($branchList)) {
            $bedOccupancyPct = round(($bedOccupancy / $bedCount) * 100, 2);
        }
        if ($totalPatients > 0) {
            $avgRevenuePerPatient = round($totalRevenue / $totalPatients, 2);
        }

        $dto = new KpiData(
            totalRevenue: $totalRevenue,
            totalPatients: $totalPatients,
            opCount: $opCount,
            ipCount: $ipCount,
            dischargeCount: $dischargeCount,
            erCount: $erCount,
            discountAmount: $discountAmount,
            netCollection: $netCollection,
            packageConsumption: $packageConsumption,
            pharmacySales: $pharmacySales,
            bedOccupancyPct: $bedOccupancyPct,
            bedOccupancy: $bedOccupancy,
            bedCount: $bedCount,
            avgRevenuePerPatient: $avgRevenuePerPatient,
            surgeryCount: $surgeryCount,
            majorSurgeries: $majorSurgeries,
        );

        return response()->json([
            'success' => true,
            'data'    => new KpiResource($dto->toArray()),
        ]);
    }

    public function encounterAnalytics(AnalyticsRequest $request): JsonResponse
    {
        $to = $request->validated('to') ?? now()->toDateString();
        $from = $request->validated('from') ?? Carbon::parse($to)->startOfMonth()->toDateString();

        return response()->json([
            'success' => true,
            'data' => $this->analytics->encounterAnalytics($request->branches(), $from, $to, $request->filters()),
        ]);
    }

    public function encounterBreakdowns(AnalyticsRequest $request, string $setting): JsonResponse
    {
        $to = $request->validated('to') ?? now()->toDateString();
        $from = $request->validated('from') ?? Carbon::parse($to)->startOfMonth()->toDateString();

        return response()->json([
            'success' => true,
            'data' => $this->analytics->encounterBreakdowns($setting, $request->branches(), $from, $to, $request->filters()),
        ]);
    }

    public function dailyTrend(AnalyticsRequest $request): JsonResponse
    {
        $branch = $request->branches();
        $from   = $request->input('from', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $to     = $request->input('to',   Carbon::now()->format('Y-m-d'));
        return response()->json(['success' => true, 'data' => $this->analytics->dailyTrend($branch, $from, $to, $request->filters())]);
    }

    public function pageComparison(AnalyticsRequest $request): JsonResponse
    {
        $branches = $request->branches();
        $allowed = $request->attributes->get('allowed_branches', []);
        $branches = $branches === 'all' ? $allowed : array_values(array_intersect($allowed, $branches));

        return response()->json(['success' => true, 'data' => $this->analytics->pageTrend(
            $request->route('module'), $branches, (int) $request->validated('year', now()->year), $request->filters(),
        )]);
    }

    public function monthlyTrend(AnalyticsRequest $request): JsonResponse
    {
        $branch = $request->branches();
        $year   = (int) $request->input('year', Carbon::now()->year);
        return response()->json(['success' => true, 'data' => $this->analytics->monthlyTrend($branch, $year, $request->filters())]);
    }

    public function deptRevenue(AnalyticsRequest $request): JsonResponse
    {
        $branch = $request->branches();
        $from   = $request->input('from', $request->input('date', Carbon::now()->format('Y-m-d')));
        $to     = $request->input('to', $from);
        return response()->json(['success' => true, 'data' => $this->analytics->deptRevenue($branch, $from, $to, $request->brmFilters())]);
    }

    public function payerMix(AnalyticsRequest $request): JsonResponse
    {
        $branch = $request->branches();
        $from   = $request->input('from', $request->input('date', Carbon::now()->format('Y-m-d')));
        $to     = $request->input('to', $from);
        return response()->json(['success' => true, 'data' => $this->analytics->payerMix($branch, $from, $to, $request->filters())]);
    }

    public function patientMix(AnalyticsRequest $request): JsonResponse
    {
        $branch = $request->branches();
        $from   = $request->input('from', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $to     = $request->input('to',   Carbon::now()->format('Y-m-d'));
        return response()->json(['success' => true, 'data' => $this->analytics->patientMix($branch, $from, $to, $request->filters())]);
    }

    public function branchComparison(AnalyticsRequest $request): JsonResponse
    {
        $from = $request->input('from', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $to   = $request->input('to',   Carbon::now()->format('Y-m-d'));
        return response()->json(['success' => true, 'data' => $this->analytics->branchComparison($from, $to, $request->branches(), $request->filters())]);
    }

    public function doctorRevenue(AnalyticsRequest $request): JsonResponse
    {
        $branch = $request->branches();
        $from   = $request->input('from', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $to     = $request->input('to',   Carbon::now()->format('Y-m-d'));
        return response()->json(['success' => true, 'data' => $this->analytics->doctorRevenue($branch, $from, $to, $request->filters())]);
    }

    public function surgeries(AnalyticsRequest $request): JsonResponse
    {
        $branch = $request->branches();
        $from   = $request->input('from', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $to     = $request->input('to',   Carbon::now()->format('Y-m-d'));
        return response()->json(['success' => true, 'data' => $this->analytics->surgeries($branch, $from, $to, $request->filters())]);
    }

    public function admissions(AnalyticsRequest $request): JsonResponse
    {
        $branch = $request->branches();
        $from   = $request->input('from', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $to     = $request->input('to',   Carbon::now()->format('Y-m-d'));
        return response()->json(['success' => true, 'data' => $this->analytics->admissions($branch, $from, $to, $request->filters())]);
    }

    public function ipDemographics(AnalyticsRequest $request): JsonResponse
    {
        $branch = $request->branches();
        $from   = $request->input('from', $request->input('date', Carbon::now()->format('Y-m-d')));
        $to     = $request->input('to', $from);
        return response()->json(['success' => true, 'data' => $this->analytics->ipDemographics($branch, $from, $to, $request->filters())]);
    }

    public function surgeryDetail(AnalyticsRequest $request): JsonResponse
    {
        $branch = $request->branches();
        $from   = $request->input('from', $request->input('date', Carbon::now()->format('Y-m-d')));
        $to     = $request->input('to', $from);
        return response()->json(['success' => true, 'data' => $this->analytics->surgeryDetail($branch, $from, $to, $request->filters())]);
    }

    public function collectionReport(AnalyticsRequest $request): JsonResponse
    {
        $branch = $request->branches();
        $from   = $request->input('from', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $to     = $request->input('to',   Carbon::now()->format('Y-m-d'));
        return response()->json(['success' => true, 'data' => $this->analytics->collectionReport($branch, $from, $to, $request->filters())]);
    }

    public function serviceRevenue(AnalyticsRequest $request): JsonResponse
    {
        $branch = $request->branches();
        $from   = $request->input('from', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $to     = $request->input('to',   Carbon::now()->format('Y-m-d'));
        return response()->json(['success' => true, 'data' => $this->analytics->serviceRevenue($branch, $from, $to, $request->filters())]);
    }

    public function doctorPerformance(AnalyticsRequest $request): JsonResponse
    {
        $branch = $request->branches();
        $from   = $request->input('from', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $to     = $request->input('to',   Carbon::now()->format('Y-m-d'));
        return response()->json(['success' => true, 'data' => $this->analytics->doctorPerformance($branch, $from, $to, $request->brmFilters())]);
    }

    public function opMetrics(AnalyticsRequest $request): JsonResponse
    {
        $branch = $request->branches();
        $from   = $request->input('from', $request->input('date', Carbon::now()->format('Y-m-d')));
        $to     = $request->input('to', $from);
        return response()->json(['success' => true, 'data' => $this->analytics->opMetrics($branch, $from, $to, $request->filters())]);
    }
}
