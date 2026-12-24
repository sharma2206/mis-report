<?php

namespace App\Repositories;

use App\Enums\Branch;
use App\Models\BillItem;
use App\Models\CashierCollection;
use App\Models\ErAdmission;
use App\Models\ImportLog;
use App\Models\IpAdmission;
use App\Models\Surgery;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class OperationalRepository
{
    public function __construct(private ?array $departments = null) {}

    public function forDepartments(?array $departments): self
    {
        return new self($departments);
    }

    public function hasBranchTotals(): bool
    {
        return $this->departments === null;
    }

    private function query(string $model, string $branch): Builder
    {
        $query = $model::where('branch', $branch);
        if ($this->hasBranchTotals()) {
            return $query;
        }

        $column = match ($model) {
            Surgery::class => 'surgery_department',
            CashierCollection::class => 'user_department',
            default => 'treating_department',
        };

        return $query->whereIn($column, $this->departments);
    }

    // ─── Census base queries ──────────────────────────────────────────────────

    private function ipCensusBase(string $branch, string $date): Builder
    {
        return $this->query(IpAdmission::class, $branch)
            ->whereDate('admission_date', '<=', $date)
            ->where(function ($q) use ($date) {
                $q->whereNull('discharge_date')
                    ->orWhereDate('discharge_date', '>', $date);
            });
    }

    private function erCensusBase(string $branch, string $date): Builder
    {
        return $this->query(ErAdmission::class, $branch)
            ->whereDate('admission_date', '<=', $date)
            ->where(function ($q) use ($date) {
                $q->whereNull('discharge_date')
                    ->orWhereDate('discharge_date', '>', $date);
            });
    }

    private function getOccupancyTrend(string $branch, string $from, string $to): array
    {
        $admissions = $this->query(IpAdmission::class, $branch)->where('admission_date', '<=', $to)
            ->where(fn(Builder $query) => $query->whereNull('discharge_date')
                ->orWhereColumn('discharge_date', '>=', 'admission_date'));
        $first = (clone $admissions)->min('admission_date');
        if ($first === null) {
            return [];
        }

        $lastAdmission = (clone $admissions)->max('admission_date');
        $lastDischarge = (clone $admissions)->whereDate('discharge_date', '<=', $to)->max('discharge_date');
        $from = max($from, $first);
        $to = max($lastAdmission, $lastDischarge ? Carbon::parse($lastDischarge)->toDateString() : $lastAdmission);
        if ($from > $to) {
            return [];
        }

        $occupied = $this->ipCensusBase($branch, Carbon::parse($from)->subDay()->toDateString())->count();
        $arrivals = (clone $admissions)->whereBetween('admission_date', [$from, $to])
            ->selectRaw('admission_date AS day, COUNT(*) AS total')->groupBy('admission_date')->pluck('total', 'day');
        $departures = (clone $admissions)->whereDate('discharge_date', '>=', $from)->whereDate('discharge_date', '<=', $to)
            ->selectRaw('DATE(discharge_date) AS day, COUNT(*) AS total')->groupByRaw('DATE(discharge_date)')->pluck('total', 'day');
        $capacity = $this->hasBranchTotals() ? Branch::from($branch)->bedCount() : 0;
        $trend = [];

        foreach (CarbonPeriod::create($from, $to) as $date) {
            $day = $date->toDateString();
            $occupied += (int) $arrivals->get($day, 0) - (int) $departures->get($day, 0);
            $trend[] = [
                'day' => $day,
                'occupancy' => $occupied,
                'occupancy_pct' => $capacity > 0 ? round(100 * $occupied / $capacity, 1) : null,
            ];
        }

        return $trend;
    }

    // ─── KPIs ────────────────────────────────────────────────────────────────

    public function getKpis(string $branch, string $date): array
    {
        $from = Carbon::parse($date)->startOfMonth()->toDateString();
        // Base queries
        $ipBase = $this->query(IpAdmission::class, $branch);
        $erBase = $this->query(ErAdmission::class, $branch);
        $surgBase = $this->query(Surgery::class, $branch);

        // Aggregate IP counts: current inpatients, today admissions/discharges, MTD admissions/discharges, pending discharges
        $pendingDate = Carbon::parse($date)->subDays(7)->toDateString();
        $ipAgg = $ipBase->clone()
            ->where('admission_date', '<=', $date)
            ->selectRaw(
                'MAX(admission_date) as latest_day,
                 SUM(CASE WHEN discharge_date IS NULL OR DATE(discharge_date) > ? THEN 1 ELSE 0 END) as current_ip,
                 SUM(CASE WHEN DATE(admission_date) = ? THEN 1 ELSE 0 END) as today_adm,
                 SUM(CASE WHEN DATE(discharge_date) = ? THEN 1 ELSE 0 END) as today_dis,
                 SUM(CASE WHEN DATE(admission_date) >= ? AND DATE(admission_date) <= ? THEN 1 ELSE 0 END) as mtd_adm,
                 SUM(CASE WHEN DATE(discharge_date) >= ? AND DATE(discharge_date) <= ? THEN 1 ELSE 0 END) as mtd_dis,
                 SUM(CASE WHEN admission_date <= ? AND (discharge_date IS NULL OR DATE(discharge_date) > ?) THEN 1 ELSE 0 END) as pending_dis',
                [$date, $date, $date, $from, $date, $from, $date, $pendingDate, $date]
            )
            ->first();

        $currentIp = (int) ($ipAgg->current_ip ?? 0);
        $todayAdm = (int) ($ipAgg->today_adm ?? 0);
        $todayDis = (int) ($ipAgg->today_dis ?? 0);
        $mtdAdm = (int) ($ipAgg->mtd_adm ?? 0);
        $mtdDis = (int) ($ipAgg->mtd_dis ?? 0);
        $pendingDis = (int) ($ipAgg->pending_dis ?? 0);

        // ER aggregations
        $erAgg = $erBase->clone()
            ->where('admission_date', '<=', $date)
            ->selectRaw(
                'MAX(admission_date) as latest_day,
                 SUM(CASE WHEN discharge_date IS NULL OR DATE(discharge_date) > ? THEN 1 ELSE 0 END) as current_er,
                 SUM(CASE WHEN DATE(admission_date) = ? THEN 1 ELSE 0 END) as today_er,
                 SUM(CASE WHEN DATE(admission_date) >= ? AND DATE(admission_date) <= ? THEN 1 ELSE 0 END) as mtd_er',
                [$date, $date, $from, $date]
            )
            ->first();

        $currentEr = (int) ($erAgg->current_er ?? 0);
        $todayEr = (int) ($erAgg->today_er ?? 0);
        $mtdEr = (int) ($erAgg->mtd_er ?? 0);

        // Surgery aggregations (today and MTD, plus category/status breakdowns)
        $surgAgg = $surgBase->clone()
            ->where('surgery_date', '<=', $date)
            ->selectRaw(
                "MAX(surgery_date) as latest_day,
                 SUM(CASE WHEN DATE(surgery_date) = ? THEN 1 ELSE 0 END) as today_surg,
                 SUM(CASE WHEN DATE(surgery_date) >= ? AND DATE(surgery_date) <= ? THEN 1 ELSE 0 END) as mtd_surg,
                 SUM(CASE WHEN DATE(surgery_date) = ? AND status = 'Completed' THEN 1 ELSE 0 END) as surg_completed,
                 SUM(CASE WHEN DATE(surgery_date) = ? AND status = 'Cancelled' THEN 1 ELSE 0 END) as surg_cancelled,
                 SUM(CASE WHEN DATE(surgery_date) = ? AND ot_surgery_type = 'Emergency' THEN 1 ELSE 0 END) as emergency_surg,
                 SUM(CASE WHEN DATE(surgery_date) = ? AND ot_surgery_type = 'Elective' THEN 1 ELSE 0 END) as elective_surg",
                [$date, $from, $date, $date, $date, $date, $date]
            )
            ->first();

        $todaySurg = (int) ($surgAgg->today_surg ?? 0);
        $mtdSurg = (int) ($surgAgg->mtd_surg ?? 0);
        $surgCompleted = (int) ($surgAgg->surg_completed ?? 0);
        $surgCancelled = (int) ($surgAgg->surg_cancelled ?? 0);
        $emergencySurg = (int) ($surgAgg->emergency_surg ?? 0);
        $electiveSurg = (int) ($surgAgg->elective_surg ?? 0);

        // OP unique patients for today
        $todayOp = $this->query(BillItem::class, $branch)->whereDate('bill_date', $date)
            ->where('patient_type', 'OP')->saleStatus()->distinct('uhid')->count('uhid');
        $latestBill = $this->query(BillItem::class, $branch)->where('bill_date', '<=', $date)->max('bill_date');
        $imports = ImportLog::where('branch', $branch)->where('report_date', '<=', $date)
            ->where('status', 'success')->whereNull('rolled_back_at')
            ->whereIn('report_type', ['ip', 'er', 'surgery', 'bill_items'])
            ->selectRaw('report_type, MAX(report_date) as latest_day')
            ->groupBy('report_type')->pluck('latest_day', 'report_type');
        $latest = [
            'ip' => max($ipAgg->latest_day, $imports->get('ip')),
            'er' => max($erAgg->latest_day, $imports->get('er')),
            'surgery' => max($surgAgg->latest_day, $imports->get('surgery')),
            'billing' => max($latestBill, $imports->get('bill_items')),
        ];

        // Average LOS remains a separate aggregated calculation
        $avgLos = $ipBase->clone()
            ->whereDate('discharge_date', '>=', $from)->whereDate('discharge_date', '<=', $date)
            ->whereNotNull('actual_los')->where('actual_los', '>', 0)
            ->avg('actual_los');

        return [
            'source_dates' => $latest,
            'current_ip' => $latest['ip'] !== null ? $currentIp : null,
            'current_er' => $latest['er'] !== null ? $currentEr : null,
            'today_admissions' => $latest['ip'] === $date ? $todayAdm : null,
            'today_discharges' => $latest['ip'] === $date || $todayDis > 0 ? $todayDis : null,
            'today_er' => $latest['er'] === $date ? $todayEr : null,
            'today_op' => $latest['billing'] === $date ? $todayOp : null,
            'today_surgeries' => $latest['surgery'] === $date ? $todaySurg : null,
            'mtd_admissions' => $latest['ip'] >= $from ? $mtdAdm : null,
            'mtd_discharges' => $latest['ip'] >= $from || $mtdDis > 0 ? $mtdDis : null,
            'mtd_er' => $latest['er'] >= $from ? $mtdEr : null,
            'mtd_surgeries' => $latest['surgery'] >= $from ? $mtdSurg : null,
            'avg_los' => $avgLos === null ? null : round((float) $avgLos, 1),
            'surg_completed' => $latest['surgery'] === $date ? $surgCompleted : null,
            'surg_cancelled' => $latest['surgery'] === $date ? $surgCancelled : null,
            'surg_emergency' => $latest['surgery'] === $date ? $emergencySurg : null,
            'surg_elective' => $latest['surgery'] === $date ? $electiveSurg : null,
            'pending_discharge' => $latest['ip'] !== null ? $pendingDis : null,
        ];
    }

    // ─── Bed Occupancy ───────────────────────────────────────────────────────

    public function getBedOccupancy(string $branch, string $date): array
    {
        $from           = Carbon::parse($date)->startOfMonth()->toDateString();
        $twoWeekAgo     = Carbon::parse($date)->subDays(13)->toDateString();

        // Reuse a base query for IpAdmission to avoid repeating branch conditions
        $ipBase = $this->query(IpAdmission::class, $branch);

        $wardBreakdown = $this->ipCensusBase($branch, $date)
            ->select('ward', DB::raw('COUNT(*) as occupied'))
            ->whereNotNull('ward')->where('ward', '!=', '')
            ->groupBy('ward')->orderByDesc('occupied')->get();

        $roomBreakdown = $this->ipCensusBase($branch, $date)
            ->select('room', DB::raw('COUNT(*) as occupied'))
            ->whereNotNull('room')->where('room', '!=', '')
            ->groupBy('room')->orderByDesc('occupied')->get();

        $billingCatBreakdown = $this->ipCensusBase($branch, $date)
            ->select('billing_category', DB::raw('COUNT(*) as occupied'))
            ->whereNotNull('billing_category')->where('billing_category', '!=', '')
            ->groupBy('billing_category')->orderByDesc('occupied')->get();

        $expectedDischarges = $this->ipCensusBase($branch, $date)
            ->whereDate('admission_date', '<=', Carbon::parse($date)->subDays(3)->toDateString())->count();

        $admTrend = $ipBase->clone()
            ->whereDate('admission_date', '>=', $twoWeekAgo)->whereDate('admission_date', '<=', $date)
            ->select(DB::raw('DATE(admission_date) as day'), DB::raw('COUNT(*) as cnt'))
            ->groupBy('day')->orderBy('day')->get();

        $occTrend = $this->getOccupancyTrend($branch, $twoWeekAgo, $date);

        $disTypeDist = $this->query(IpAdmission::class, $branch)
            ->whereDate('discharge_date', '>=', $from)->whereDate('discharge_date', '<=', $date)
            ->whereNotNull('discharge_type')->where('discharge_type', '!=', '')
            ->select('discharge_type', DB::raw('COUNT(*) as cnt'))
            ->groupBy('discharge_type')->orderByDesc('cnt')->get();

        return [
            'ward_breakdown'    => $wardBreakdown,
            'room_breakdown'    => $roomBreakdown,
            'billing_cat'       => $billingCatBreakdown,
            'expected_discharges'   => $expectedDischarges,
            'adm_trend'             => $admTrend,
            'occ_trend'             => $occTrend,
            'dis_type_dist'         => $disTypeDist,
        ];
    }

    // ─── Admission & Discharge Stats ─────────────────────────────────────────

    public function getAdmissionStats(string $branch, string $from, string $to): array
    {
        $ipBase = $this->query(IpAdmission::class, $branch);
        $erBase = $this->query(ErAdmission::class, $branch);

        $admByType = $ipBase->clone()
            ->whereDate('admission_date', '>=', $from)->whereDate('admission_date', '<=', $to)
            ->whereNotNull('admission_type')->where('admission_type', '!=', '')
            ->select('admission_type', DB::raw('COUNT(*) as cnt'))
            ->groupBy('admission_type')->orderByDesc('cnt')->get();

        $admBySource = $ipBase->clone()
            ->whereDate('admission_date', '>=', $from)->whereDate('admission_date', '<=', $to)
            ->whereNotNull('admission_source')->where('admission_source', '!=', '')
            ->select('admission_source', DB::raw('COUNT(*) as cnt'))
            ->groupBy('admission_source')->orderByDesc('cnt')->get();

        $admTrend = $ipBase->clone()
            ->whereDate('admission_date', '>=', $from)->whereDate('admission_date', '<=', $to)
            ->select(DB::raw('DATE(admission_date) as day'), DB::raw('COUNT(*) as admissions'))
            ->groupBy('day')->orderBy('day')->get();

        $disTrend = $ipBase->clone()
            ->whereDate('discharge_date', '>=', $from)->whereDate('discharge_date', '<=', $to)
            ->select(DB::raw('DATE(discharge_date) as day'), DB::raw('COUNT(*) as discharges'))
            ->groupBy('day')->orderBy('day')->get();

        $erTrend = $erBase->clone()
            ->whereDate('admission_date', '>=', $from)->whereDate('admission_date', '<=', $to)
            ->select(DB::raw('DATE(admission_date) as day'), DB::raw('COUNT(*) as er_count'))
            ->groupBy('day')->orderBy('day')->get();

        $disByType = $ipBase->clone()
            ->whereDate('discharge_date', '>=', $from)->whereDate('discharge_date', '<=', $to)
            ->whereNotNull('discharge_type')->where('discharge_type', '!=', '')
            ->select('discharge_type', DB::raw('COUNT(*) as cnt'))
            ->groupBy('discharge_type')->orderByDesc('cnt')->get();

        $admByDept = $ipBase->clone()
            ->whereDate('admission_date', '>=', $from)->whereDate('admission_date', '<=', $to)
            ->whereNotNull('treating_department')->where('treating_department', '!=', '')
            ->select('treating_department', DB::raw('COUNT(*) as cnt'))
            ->groupBy('treating_department')->orderByDesc('cnt')->limit(15)->get();

        $admByPayer = $ipBase->clone()
            ->whereDate('admission_date', '>=', $from)->whereDate('admission_date', '<=', $to)
            ->whereNotNull('payer_type')
            ->select('payer_type', DB::raw('COUNT(*) as cnt'))
            ->groupBy('payer_type')->orderByDesc('cnt')->get();

        // Consolidate scalar aggregations into a single query to reduce DB round-trips
        $scalarAgg = $ipBase->clone()
            ->whereDate('admission_date', '>=', $from)->whereDate('admission_date', '<=', $to)
            ->select(
                DB::raw('SUM(CASE WHEN high_risk = 1 THEN 1 ELSE 0 END) as high_risk'),
                DB::raw('SUM(CASE WHEN mlc = 1 THEN 1 ELSE 0 END) as mlc_cases')
            )
            ->first();

        $highRisk = (int) ($scalarAgg->high_risk ?? 0);
        $mlcCases = (int) ($scalarAgg->mlc_cases ?? 0);

        return [
            'adm_by_type' => $admByType,
            'adm_by_source' => $admBySource,
            'adm_trend' => $admTrend,
            'dis_trend' => $disTrend,
            'er_trend' => $erTrend,
            'dis_by_type' => $disByType,
            'adm_by_dept' => $admByDept,
            'adm_by_payer' => $admByPayer,
            'high_risk' => $highRisk,
            'mlc_cases' => $mlcCases,
        ];
    }

    // ─── Patient Census ──────────────────────────────────────────────────────

    public function getCensus(string $branch, string $date): array
    {
        // Reuse ipCensusBase to avoid repeating the same base builder
        $ipBase = $this->ipCensusBase($branch, $date);

        $wardCensus = $ipBase->clone()
            ->select('ward', DB::raw('COUNT(*) as patients'))
            ->whereNotNull('ward')->where('ward', '!=', '')
            ->groupBy('ward')->orderByDesc('patients')->get();
        $deptCensus = $ipBase->clone()
            ->select(
                'treating_department',
                DB::raw('COUNT(*) as patients'),
                DB::raw('SUM(CASE WHEN gender IN ("M","Male") THEN 1 ELSE 0 END) as male'),
                DB::raw('SUM(CASE WHEN gender IN ("F","Female") THEN 1 ELSE 0 END) as female')
            )
            ->whereNotNull('treating_department')->where('treating_department', '!=', '')
            ->groupBy('treating_department')->orderByDesc('patients')->get();
        $doctorCensus = $ipBase->clone()
            ->select('treating_doctor', 'treating_department', DB::raw('COUNT(*) as patients'))
            ->whereNotNull('treating_doctor')->where('treating_doctor', '!=', '')
            ->groupBy('treating_doctor', 'treating_department')->orderByDesc('patients')->get();
        $genderDist = $ipBase->clone()
            ->select('gender', DB::raw('COUNT(*) as cnt'))
            ->whereNotNull('gender')->where('gender', '!=', '')
            ->groupBy('gender')->get();
        $ageDist = $ipBase->clone()
            ->select(
                DB::raw("CASE
                    WHEN age < 1  THEN 'Infant (<1)'
                    WHEN age <= 12 THEN 'Child (1-12)'
                    WHEN age <= 17 THEN 'Teen (13-17)'
                    WHEN age <= 35 THEN 'Young (18-35)'
                    WHEN age <= 60 THEN 'Adult (36-60)'
                    ELSE 'Senior (60+)'
                END as age_group"),
                DB::raw('COUNT(*) as cnt'),
                DB::raw('MIN(age) as min_age')
            )
            ->whereNotNull('age')
            ->groupBy('age_group')->orderBy('min_age')->get();
        $payerDist = $ipBase->clone()
            ->select('payer_type', DB::raw('COUNT(*) as cnt'))
            ->whereNotNull('payer_type')
            ->groupBy('payer_type')->orderByDesc('cnt')->get();
        $insuranceDist = $ipBase->clone()
            ->select('payer_name', 'payer_type', DB::raw('COUNT(*) as cnt'))
            ->whereIn('payer_type', ['tpa', 'insurance', 'corporate'])
            ->whereNotNull('payer_name')->where('payer_name', '!=', '')
            ->groupBy('payer_name', 'payer_type')->orderByDesc('cnt')->limit(15)->get();

        $dailyCensus = array_map(
            static fn(array $row) => ['day' => $row['day'], 'census' => $row['occupancy']],
            $this->getOccupancyTrend($branch, Carbon::parse($date)->subDays(13)->toDateString(), $date),
        );

        $erCensus = $this->erCensusBase($branch, $date)
            ->select('treating_department', DB::raw('COUNT(*) as patients'))
            ->whereNotNull('treating_department')
            ->groupBy('treating_department')->orderByDesc('patients')->get();

        return [
            'ward_census' => $wardCensus,
            'dept_census' => $deptCensus,
            'doctor_census' => $doctorCensus,
            'gender_dist' => $genderDist,
            'age_dist' => $ageDist,
            'payer_dist' => $payerDist,
            'insurance_dist' => $insuranceDist,
            'daily_census' => $dailyCensus,
            'er_census' => $erCensus,
        ];
    }

    // ─── Surgery Operations ──────────────────────────────────────────────────

    public function getSurgeryStats(string $branch, string $date, string $from): array
    {
        $today = $this->query(Surgery::class, $branch)->whereDate('surgery_date', $date);
        $mtdBase = $this->query(Surgery::class, $branch)
            ->whereDate('surgery_date', '>=', $from)->whereDate('surgery_date', '<=', $date);

        $todayRow = $today->clone()
            ->select(
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(CASE WHEN status = "Completed" THEN 1 ELSE 0 END) as completed'),
                DB::raw('SUM(CASE WHEN status = "Cancelled" THEN 1 ELSE 0 END) as cancelled'),
                DB::raw('SUM(CASE WHEN status = "Postponed" THEN 1 ELSE 0 END) as postponed'),
                DB::raw('SUM(CASE WHEN ot_surgery_type = "Emergency" THEN 1 ELSE 0 END) as emergency'),
                DB::raw('SUM(CASE WHEN ot_surgery_type = "Elective" THEN 1 ELSE 0 END) as elective'),
                DB::raw('SUM(CASE WHEN surgery_category = "Major" THEN 1 ELSE 0 END) as major'),
                DB::raw('SUM(CASE WHEN surgery_category = "Minor" THEN 1 ELSE 0 END) as minor')
            )
            ->first();

        $todayStats = [
            'total' => (int) ($todayRow->total ?? 0),
            'completed' => (int) ($todayRow->completed ?? 0),
            'cancelled' => (int) ($todayRow->cancelled ?? 0),
            'postponed' => (int) ($todayRow->postponed ?? 0),
            'emergency' => (int) ($todayRow->emergency ?? 0),
            'elective' => (int) ($todayRow->elective ?? 0),
            'major' => (int) ($todayRow->major ?? 0),
            'minor' => (int) ($todayRow->minor ?? 0),
        ];

        $otRooms = $mtdBase->clone()
            ->select(
                'ot_name',
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(CASE WHEN status = "Completed" THEN 1 ELSE 0 END) as completed'),
                DB::raw('SUM(CASE WHEN status = "Cancelled" THEN 1 ELSE 0 END) as cancelled'),
                DB::raw('SUM(CASE WHEN ot_surgery_type = "Emergency" THEN 1 ELSE 0 END) as emergency')
            )
            ->whereNotNull('ot_name')->where('ot_name', '!=', '')
            ->groupBy('ot_name')->orderByDesc('total')->get();

        $surgeonPerf = $mtdBase->clone()
            ->select(
                'performing_surgeon',
                'surgeon_department',
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(CASE WHEN status = "Completed" THEN 1 ELSE 0 END) as completed'),
                DB::raw('SUM(CASE WHEN ot_surgery_type = "Emergency" THEN 1 ELSE 0 END) as emergency'),
                DB::raw('SUM(CASE WHEN surgery_category = "Major" THEN 1 ELSE 0 END) as major')
            )
            ->whereNotNull('performing_surgeon')->where('performing_surgeon', '!=', '')
            ->groupBy('performing_surgeon', 'surgeon_department')->orderByDesc('total')->limit(20)->get();

        $surgTrend = $mtdBase->clone()
            ->select(
                DB::raw('DATE(surgery_date) as day'),
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(CASE WHEN status = "Completed" THEN 1 ELSE 0 END) as completed'),
                DB::raw('SUM(CASE WHEN ot_surgery_type = "Emergency" THEN 1 ELSE 0 END) as emergency'),
                DB::raw('SUM(CASE WHEN ot_surgery_type = "Elective" THEN 1 ELSE 0 END) as elective')
            )
            ->groupBy('day')->orderBy('day')->get();

        $surgByDept = $mtdBase->clone()
            ->select(
                'surgery_department',
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(CASE WHEN surgery_category = "Major" THEN 1 ELSE 0 END) as major'),
                DB::raw('SUM(CASE WHEN status = "Completed" THEN 1 ELSE 0 END) as completed')
            )
            ->whereNotNull('surgery_department')->where('surgery_department', '!=', '')
            ->groupBy('surgery_department')->orderByDesc('total')->get();

        $mtdRow = $mtdBase->clone()
            ->select(
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(CASE WHEN status = "Completed" THEN 1 ELSE 0 END) as completed'),
                DB::raw('SUM(CASE WHEN status = "Cancelled" THEN 1 ELSE 0 END) as cancelled'),
                DB::raw('SUM(CASE WHEN ot_surgery_type = "Emergency" THEN 1 ELSE 0 END) as emergency'),
                DB::raw('SUM(CASE WHEN ot_surgery_type = "Elective" THEN 1 ELSE 0 END) as elective'),
                DB::raw('SUM(CASE WHEN surgery_category = "Major" THEN 1 ELSE 0 END) as major')
            )
            ->first();

        $mtdStats = [
            'total' => (int) ($mtdRow->total ?? 0),
            'completed' => (int) ($mtdRow->completed ?? 0),
            'cancelled' => (int) ($mtdRow->cancelled ?? 0),
            'emergency' => (int) ($mtdRow->emergency ?? 0),
            'elective' => (int) ($mtdRow->elective ?? 0),
            'major' => (int) ($mtdRow->major ?? 0),
        ];

        return [
            'today' => $todayStats,
            'mtd' => $mtdStats,
            'ot_rooms' => $otRooms,
            'surgeons' => $surgeonPerf,
            'trend' => $surgTrend,
            'by_dept' => $surgByDept,
        ];
    }

    // ─── Department Operations ───────────────────────────────────────────────

    public function getDepartmentOps(string $branch, string $from, string $to): array
    {
        $revenue = $this->query(BillItem::class, $branch)
            ->whereDate('bill_date', '>=', $from)->whereDate('bill_date', '<=', $to)
            ->netRevenue()
            ->whereNotNull('treating_department')->where('treating_department', '!=', '')
            ->select(
                'treating_department',
                DB::raw('SUM(net_amount) as revenue'),
                DB::raw('SUM(discount_amount) as total_discount'),
                DB::raw("COUNT(DISTINCT CASE WHEN status IN ('Sale', 'Active') THEN uhid END) as patients"),
                DB::raw('COUNT(*) as transactions')
            )
            ->groupBy('treating_department')->orderByDesc('revenue')->get();

        $ipStats = $this->query(IpAdmission::class, $branch)
            ->whereDate('admission_date', '>=', $from)->whereDate('admission_date', '<=', $to)
            ->whereNotNull('treating_department')->where('treating_department', '!=', '')
            ->select(
                'treating_department',
                DB::raw('COUNT(*) as admissions'),
                DB::raw('AVG(actual_los) as avg_los')
            )
            ->groupBy('treating_department')->get()->keyBy('treating_department');

        $disStats = $this->query(IpAdmission::class, $branch)
            ->whereDate('discharge_date', '>=', $from)->whereDate('discharge_date', '<=', $to)
            ->whereNotNull('treating_department')->where('treating_department', '!=', '')
            ->select('treating_department', DB::raw('COUNT(*) as discharges'))
            ->groupBy('treating_department')->get()->keyBy('treating_department');

        $census = $this->ipCensusBase($branch, $to)
            ->select('treating_department', DB::raw('COUNT(*) as current_patients'))
            ->whereNotNull('treating_department')->where('treating_department', '!=', '')
            ->groupBy('treating_department')->get()->keyBy('treating_department');

        return $revenue->map(function ($row) use ($ipStats, $disStats, $census) {
            $ip = $ipStats->get($row->treating_department);
            $dis = $disStats->get($row->treating_department);
            $cen = $census->get($row->treating_department);
            $rev = (float) $row->revenue;
            $pat = (int) $row->patients;

            return [
                'department' => $row->treating_department,
                'revenue' => $rev,
                'total_discount' => (float) $row->total_discount,
                'patients' => $pat,
                'transactions' => (int) $row->transactions,
                'admissions' => $ip ? (int) $ip->admissions : 0,
                'discharges' => $dis ? (int) $dis->discharges : 0,
                'current_patients' => $cen ? (int) $cen->current_patients : 0,
                'avg_los' => $ip ? round((float) $ip->avg_los, 1) : null,
                'avg_revenue' => $pat > 0 ? round($rev / $pat, 2) : 0,
            ];
        })->values()->toArray();
    }

    // ─── Doctor Operations ───────────────────────────────────────────────────

    public function getDoctorOps(string $branch, string $from, string $to): array
    {
        $revenue = $this->query(BillItem::class, $branch)
            ->whereDate('bill_date', '>=', $from)->whereDate('bill_date', '<=', $to)
            ->netRevenue()
            ->whereNotNull('treating_doctor')->where('treating_doctor', '!=', '')
            ->select(
                'treating_doctor',
                'treating_department',
                DB::raw('SUM(net_amount) as revenue'),
                DB::raw('SUM(CASE WHEN patient_type="OP" THEN net_amount ELSE 0 END) as op_revenue'),
                DB::raw('SUM(CASE WHEN patient_type="IP" THEN net_amount ELSE 0 END) as ip_revenue'),
                DB::raw('SUM(CASE WHEN patient_type="ER" THEN net_amount ELSE 0 END) as er_revenue'),
                DB::raw("COUNT(DISTINCT CASE WHEN status IN ('Sale', 'Active') THEN uhid END) as patients"),
                DB::raw('SUM(discount_amount) as total_discount')
            )
            ->groupBy('treating_doctor', 'treating_department')->orderByDesc('revenue')->limit(30)->get();

        $ipStats = $this->query(IpAdmission::class, $branch)
            ->whereDate('admission_date', '>=', $from)->whereDate('admission_date', '<=', $to)
            ->whereNotNull('treating_doctor')->where('treating_doctor', '!=', '')
            ->select('treating_doctor', DB::raw('COUNT(*) as admissions'), DB::raw('AVG(actual_los) as avg_los'))
            ->groupBy('treating_doctor')->get()->keyBy('treating_doctor');

        $disStats = $this->query(IpAdmission::class, $branch)
            ->whereDate('discharge_date', '>=', $from)->whereDate('discharge_date', '<=', $to)
            ->whereNotNull('treating_doctor')->where('treating_doctor', '!=', '')
            ->select('treating_doctor', DB::raw('COUNT(*) as discharges'))
            ->groupBy('treating_doctor')->get()->keyBy('treating_doctor');

        $census = $this->ipCensusBase($branch, $to)
            ->select('treating_doctor', DB::raw('COUNT(*) as current_patients'))
            ->whereNotNull('treating_doctor')->where('treating_doctor', '!=', '')
            ->groupBy('treating_doctor')->get()->keyBy('treating_doctor');

        return $revenue->map(function ($row) use ($ipStats, $disStats, $census) {
            $ip = $ipStats->get($row->treating_doctor);
            $dis = $disStats->get($row->treating_doctor);
            $cen = $census->get($row->treating_doctor);

            return [
                'doctor' => $row->treating_doctor,
                'department' => $row->treating_department,
                'revenue' => (float) $row->revenue,
                'op_revenue' => (float) $row->op_revenue,
                'ip_revenue' => (float) $row->ip_revenue,
                'er_revenue' => (float) $row->er_revenue,
                'patients' => (int) $row->patients,
                'total_discount' => (float) $row->total_discount,
                'admissions' => $ip ? (int) $ip->admissions : 0,
                'discharges' => $dis ? (int) $dis->discharges : 0,
                'current_patients' => $cen ? (int) $cen->current_patients : 0,
                'avg_los' => $ip ? round((float) $ip->avg_los, 1) : null,
            ];
        })->values()->toArray();
    }

    // ─── Operational Alerts ──────────────────────────────────────────────────

    public function getAlerts(string $branch, string $date, int $bedCount): array
    {
        $alerts = [];
        $from = Carbon::parse($date)->startOfMonth()->toDateString();

        // Bed occupancy
        $census = $this->ipCensusBase($branch, $date)->count();
        if ($bedCount > 0) {
            $pct = ($census / $bedCount) * 100;
            if ($pct >= 90) {
                $alerts[] = [
                    'type' => 'critical',
                    'code' => 'HIGH_OCCUPANCY',
                    'icon' => 'bed',
                    'title' => 'Critical Bed Occupancy',
                    'message' => 'Occupancy at ' . round($pct) . "% — {$census} of {$bedCount} beds occupied",
                ];
            } elseif ($pct >= 80) {
                $alerts[] = [
                    'type' => 'warning',
                    'code' => 'ELEVATED_OCCUPANCY',
                    'icon' => 'bed',
                    'title' => 'Elevated Bed Occupancy',
                    'message' => 'Occupancy at ' . round($pct) . "% — {$census} of {$bedCount} beds occupied",
                ];
            }
        }

        // No admissions today
        $kpis = $this->getKpis($branch, $date);
        if ($kpis['today_admissions'] === 0) {
            $alerts[] = [
                'type' => 'warning',
                'code' => 'NO_ADMISSIONS',
                'icon' => 'user-plus',
                'title' => 'No Admissions Today',
                'message' => 'No IP admissions recorded for today',
            ];
        }

        // No ER cases
        if ($kpis['today_er'] === 0) {
            $alerts[] = [
                'type' => 'info',
                'code' => 'NO_ER',
                'icon' => 'ambulance',
                'title' => 'No ER Cases Today',
                'message' => 'No emergency admissions recorded today',
            ];
        }

        // No surgical cases
        $todaySurg = $kpis['today_surgeries'];
        if ($todaySurg === 0) {
            $alerts[] = [
                'type' => 'info',
                'code' => 'NO_SURGERY',
                'icon' => 'scissors',
                'title' => 'No OT Cases Today',
                'message' => 'No surgeries recorded for today',
            ];
        }

        // High cancellation rate
        if ($todaySurg > 0) {
            $cancelled = $kpis['surg_cancelled'];
            $cancelPct = ($cancelled / $todaySurg) * 100;
            if ($cancelPct >= 20) {
                $alerts[] = [
                    'type' => 'warning',
                    'code' => 'HIGH_CANCEL_RATE',
                    'icon' => 'x-circle',
                    'title' => 'High OT Cancellation Rate',
                    'message' => round($cancelPct) . "% surgeries cancelled today ({$cancelled}/{$todaySurg})",
                ];
            }
        }

        // High average LOS
        $avgLos = $this->query(IpAdmission::class, $branch)
            ->whereDate('discharge_date', '>=', $from)->whereDate('discharge_date', '<=', $date)
            ->whereNotNull('actual_los')->avg('actual_los');
        if ($avgLos && $avgLos > 7) {
            $alerts[] = [
                'type' => 'warning',
                'code' => 'HIGH_LOS',
                'icon' => 'clock',
                'title' => 'High Average LOS',
                'message' => 'Average Length of Stay is ' . round($avgLos, 1) . ' days this month',
            ];
        }

        // Long-stay patients (admitted > 7 days, still in)
        $pendingDis = $this->ipCensusBase($branch, $date)
            ->whereDate('admission_date', '<=', Carbon::parse($date)->subDays(7)->toDateString())->count();
        if ($pendingDis > 3) {
            $alerts[] = [
                'type' => 'warning',
                'code' => 'PENDING_DISCHARGE',
                'icon' => 'alert-triangle',
                'title' => 'Pending Long-Stay Discharges',
                'message' => "{$pendingDis} patients admitted 7+ days ago are still in-ward",
            ];
        }

        // Missing bill data
        if ($kpis['source_dates']['billing'] !== $date) {
            $alerts[] = [
                'type' => 'critical',
                'code' => 'MISSING_BILLS',
                'icon' => 'file-x',
                'title' => 'Missing Bill Data',
                'message' => 'No bill items found for today. Upload the bill items CSV.',
            ];
        }

        // No cash collection
        $cashToday = $this->query(CashierCollection::class, $branch)->whereDate('collection_date', $date)
            ->where('payer_type', 'cash')->sum('paid_amount');
        if ((float) $cashToday == 0) {
            $alerts[] = [
                'type' => 'warning',
                'code' => 'NO_CASH',
                'icon' => 'banknote',
                'title' => 'No Cash Collection Today',
                'message' => 'Zero cash collections recorded today',
            ];
        }

        return $alerts;
    }

    // ─── Analytics Trends ────────────────────────────────────────────────────

    public function getAnalyticsTrends(string $branch, string $from, string $to): array
    {
        $admTrend = $this->query(IpAdmission::class, $branch)
            ->whereDate('admission_date', '>=', $from)->whereDate('admission_date', '<=', $to)
            ->select(DB::raw('DATE(admission_date) as day'), DB::raw('COUNT(*) as admissions'))
            ->groupBy('day')->orderBy('day')->get();

        $disTrend = $this->query(IpAdmission::class, $branch)
            ->whereDate('discharge_date', '>=', $from)->whereDate('discharge_date', '<=', $to)
            ->select(DB::raw('DATE(discharge_date) as day'), DB::raw('COUNT(*) as discharges'))
            ->groupBy('day')->orderBy('day')->get();

        $erTrend = $this->query(ErAdmission::class, $branch)
            ->whereDate('admission_date', '>=', $from)->whereDate('admission_date', '<=', $to)
            ->select(DB::raw('DATE(admission_date) as day'), DB::raw('COUNT(*) as er'))
            ->groupBy('day')->orderBy('day')->get();

        $surgTrend = $this->query(Surgery::class, $branch)
            ->whereDate('surgery_date', '>=', $from)->whereDate('surgery_date', '<=', $to)
            ->select(DB::raw('DATE(surgery_date) as day'), DB::raw('COUNT(*) as surgeries'))
            ->groupBy('day')->orderBy('day')->get();

        $occTrend = $this->getOccupancyTrend($branch, $from, $to);

        $losTrend = $this->query(IpAdmission::class, $branch)
            ->whereDate('discharge_date', '>=', $from)->whereDate('discharge_date', '<=', $to)
            ->whereNotNull('actual_los')->where('actual_los', '>', 0)
            ->select(DB::raw('DATE(discharge_date) as day'), DB::raw('ROUND(AVG(actual_los),1) as avg_los'))
            ->groupBy('day')->orderBy('day')->get();

        $deptLoad = $this->query(BillItem::class, $branch)
            ->whereDate('bill_date', '>=', $from)->whereDate('bill_date', '<=', $to)
            ->netRevenue()->whereNotNull('treating_department')->where('treating_department', '!=', '')
            ->select(
                'treating_department',
                DB::raw("COUNT(DISTINCT CASE WHEN status IN ('Sale', 'Active') THEN uhid END) as patients"),
                DB::raw('SUM(net_amount) as revenue')
            )
            ->groupBy('treating_department')->orderByDesc('revenue')->limit(12)->get();

        $wardOcc = $this->ipCensusBase($branch, $to)
            ->select('ward', DB::raw('COUNT(*) as patients'))
            ->whereNotNull('ward')->where('ward', '!=', '')
            ->groupBy('ward')->orderByDesc('patients')->get();

        $doctorWorkload = $this->query(BillItem::class, $branch)
            ->whereDate('bill_date', '>=', $from)->whereDate('bill_date', '<=', $to)
            ->netRevenue()->whereNotNull('treating_doctor')->where('treating_doctor', '!=', '')
            ->select(
                'treating_doctor',
                DB::raw("COUNT(DISTINCT CASE WHEN status IN ('Sale', 'Active') THEN uhid END) as patients"),
                DB::raw('SUM(net_amount) as revenue')
            )
            ->groupBy('treating_doctor')->orderByDesc('patients')->limit(12)->get();

        $otUtilization = $this->query(Surgery::class, $branch)
            ->whereDate('surgery_date', '>=', $from)->whereDate('surgery_date', '<=', $to)
            ->whereNotNull('ot_name')
            ->select(
                'ot_name',
                DB::raw('COUNT(*) as total'),
                DB::raw('SUM(CASE WHEN status="Completed" THEN 1 ELSE 0 END) as completed'),
                DB::raw('SUM(CASE WHEN ot_surgery_type="Emergency" THEN 1 ELSE 0 END) as emergency')
            )
            ->groupBy('ot_name')->orderByDesc('total')->get();

        return [
            'adm_trend' => $admTrend,
            'dis_trend' => $disTrend,
            'er_trend' => $erTrend,
            'surg_trend' => $surgTrend,
            'occ_trend' => $occTrend,
            'los_trend' => $losTrend,
            'dept_load' => $deptLoad,
            'ward_occ' => $wardOcc,
            'doctor_workload' => $doctorWorkload,
            'ot_utilization' => $otUtilization,
        ];
    }
}
