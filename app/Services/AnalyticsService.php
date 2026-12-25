<?php

namespace App\Services;

use App\Enums\Branch;
use App\Models\BillItem;
use App\Models\CashierCollection;
use App\Models\ErAdmission;
use App\Models\IpAdmission;
use App\Models\Surgery;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AnalyticsService
{
    private const OP_VISIT_COUNT = 'COUNT(DISTINCT branch, '.BillItem::ENCOUNTER_VISIT_KEY.')';
    private const ENCOUNTER_GROUP_LIMIT = 20;

    public function encounterAnalytics(string|array $branch, string $from, string $to, array $filters = []): array
    {
        $bills = BillItem::forBranch($branch)
            ->applyFilters($filters)
            ->whereBetween('bill_date', [$from, $to]);
        $opVisits = (clone $bills)->saleStatus()->where('patient_type', 'OP')
            ->selectRaw('bill_date as day, '.self::OP_VISIT_COUNT.' as volume')
            ->groupBy('day')->pluck('volume', 'day');
        $ipAdmissions = IpAdmission::forBranch($branch)->applyFilters($filters)
            ->whereBetween('admission_date', [$from, $to])
            ->selectRaw('admission_date as day, COUNT(*) as volume')
            ->groupBy('day')->pluck('volume', 'day');
        $ipDischarges = IpAdmission::forBranch($branch)->applyFilters($filters)
            ->dischargedBetween($from, $to)
            ->selectRaw('DATE(discharge_date) as day, COUNT(*) as volume')
            ->groupBy('day')->pluck('volume', 'day');
        $erVisits = ErAdmission::forBranch($branch)->applyFilters($filters)
            ->whereBetween('admission_date', [$from, $to])
            ->selectRaw('admission_date as day, COUNT(*) as volume')
            ->groupBy('day')->pluck('volume', 'day');
        $revenue = $bills->encounterRevenue()
            ->whereIn('patient_type', ['OP', 'IP', 'ER'])
            ->selectRaw('bill_date as day, patient_type, SUM(net_amount) as revenue')
            ->groupBy('day', 'patient_type')->get()->groupBy('day')
            ->map(fn (Collection $rows) => $rows->pluck('revenue', 'patient_type'));

        $totals = [];
        $daily = [];
        $volumes = ['OP' => $opVisits, 'IP' => $ipAdmissions, 'ER' => $erVisits];
        $days = $opVisits->keys()->merge($ipAdmissions->keys())->merge($ipDischarges->keys())->merge($erVisits->keys())
            ->merge($revenue->keys())->unique()->sort();

        foreach ($volumes as $type => $counts) {
            $totals[$type] = [
                'volume' => (int) $counts->sum(),
                'revenue' => round($revenue->sum(fn (Collection $byType) => $byType->get($type, 0)), 2),
            ];
        }

        foreach ($days as $day) {
            $row = ['day' => $day, 'ip_discharges' => (int) $ipDischarges->get($day, 0)];
            foreach ($volumes as $type => $counts) {
                $row[$type] = [
                    'volume' => (int) $counts->get($day, 0),
                    'revenue' => (float) ($revenue->get($day)?->get($type) ?? 0),
                ];
            }
            $daily[] = $row;
        }

        return ['totals' => $totals, 'ip_discharges' => (int) $ipDischarges->sum(), 'daily' => $daily];
    }

    public function encounterBreakdowns(string $setting, string|array $branch, string $from, string $to, array $filters = []): array
    {
        $bills = BillItem::forBranch($branch)->applyFilters($filters)->whereBetween('bill_date', [$from, $to]);
        $volume = match ($setting) {
            'op' => BillItem::opVisitRepresentatives($bills),
            'ip' => IpAdmission::forBranch($branch)->applyFilters($filters)->whereBetween('admission_date', [$from, $to]),
            'er' => ErAdmission::forBranch($branch)->applyFilters($filters)->whereBetween('admission_date', [$from, $to]),
        };
        $revenue = (clone $bills)->encounterRevenue()->where('patient_type', strtoupper($setting));
        $groups = [
            'departments' => $this->groupEncounterRows($volume, 'treating_department'),
            'doctors' => $this->groupEncounterRows($volume, $setting === 'er' ? 'doctor_name' : 'treating_doctor'),
            'payer_types' => $this->groupEncounterRows($volume, 'payer_type'),
            'services' => $this->groupEncounterRows($revenue, 'service_type', revenue: true),
        ];
        $indicators = [];

        if ($setting === 'ip') {
            $discharges = IpAdmission::forBranch($branch)->applyFilters($filters)->dischargedBetween($from, $to);
            $groups['wards'] = $this->groupEncounterRows($volume, 'ward');
            $groups['admission_types'] = $this->groupEncounterRows($volume, 'admission_type');
            $groups['discharge_types'] = $this->groupEncounterRows($discharges, 'discharge_type');
            $stay = (clone $discharges)->where('actual_los', '>=', 0)
                ->selectRaw('AVG(actual_los) as average_days, COUNT(*) as recorded')->first();
            $indicators['average_los'] = $stay->average_days === null ? null : round((float) $stay->average_days, 2);
            $indicators['los_records'] = (int) $stay->recorded;
        }

        if ($setting === 'er') {
            $groups['admission_types'] = $this->groupEncounterRows($volume, 'admission_type');
            $groups['statuses'] = $this->groupEncounterRows($volume, 'status');
            $indicators['short_stays'] = (clone $volume)->where('short_stay', true)->count();
        }

        return ['groups' => $groups, 'indicators' => $indicators, 'group_limit' => self::ENCOUNTER_GROUP_LIMIT];
    }

    private function groupEncounterRows(Builder $query, string $column, bool $revenue = false): Collection
    {
        $category = "NULLIF(TRIM({$column}), '')";
        $amount = $revenue ? ', SUM(net_amount) as revenue' : '';

        return (clone $query)->selectRaw("{$category} as category, COUNT(*) as records{$amount}")
            ->groupBy('category')->orderByDesc($revenue ? 'revenue' : 'records')->orderBy('category')
            ->limit(self::ENCOUNTER_GROUP_LIMIT)->get()->map(fn ($row) => [
                'category' => $row->category,
                'records' => (int) $row->records,
                ...($revenue ? ['revenue' => (float) $row->revenue] : []),
            ]);
    }

    // ─── Daily trend ─────────────────────────────────────────────────────────

    public function dailyTrend(string|array $branch, string $from, string $to, array $filters = []): Collection
    {
        return BillItem::selectRaw('bill_date as day')
            ->withRevenueBreakdown()
            ->forBranch($branch)
            ->applyFilters($filters)
            ->whereBetween('bill_date', [$from, $to])
            ->netRevenue()
            ->groupBy('day')
            ->orderBy('day')
            ->get();
    }

    // ─── Monthly trend ────────────────────────────────────────────────────────

    public function monthlyTrend(string|array $branch, int $year, array $filters = []): array
    {
        $bills = BillItem::forBranch($branch)->applyFilters($filters);
        $admissions = IpAdmission::forBranch($branch)->applyFilters($filters);
        $rows = $this->monthlyRows(
            (clone $bills)->netRevenue(),
            'bill_date',
            $year,
            "SUM(net_amount) as revenue, COUNT(DISTINCT CASE WHEN status IN ('Sale', 'Active') THEN uhid END) as patients",
        );
        $opVisits = $this->monthlyOpVisits($bills, $year);
        $ipAdmissions = $this->monthlyRows(clone $admissions, 'admission_date', $year);
        $ipDischarges = $this->monthlyRows($admissions, 'discharge_date', $year);
        $erVisits = $this->monthlyRows(
            ErAdmission::forBranch($branch)->applyFilters($filters), 'admission_date', $year,
        );
        $surgeries = $this->monthlyRows(
            Surgery::forBranch($branch)->applyFilters($filters), 'surgery_date', $year,
        );
        $collections = $this->monthlyRows(
            CashierCollection::forBranch($branch)->applyFilters($filters),
            'collection_date',
            $year,
            'SUM(paid_amount) as amount, COUNT(*) as volume',
        );

        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[] = [
                'month' => $m,
                'label' => Carbon::createFromDate($year, $m, 1)->format('M'),
                'revenue' => (float) ($rows[$m]->revenue ?? 0),
                'patients' => (int) ($rows[$m]->patients ?? 0),
                'has_data' => $rows->has($m),
                'op_visits' => $opVisits[$m]->op_visits ?? null,
                'ip_admissions' => $ipAdmissions[$m]->volume ?? null,
                'ip_discharges' => $ipDischarges[$m]->volume ?? null,
                'er_visits' => $erVisits[$m]->volume ?? null,
                'surgeries' => $surgeries[$m]->volume ?? null,
                'collections' => isset($collections[$m]) ? (float) $collections[$m]->amount : null,
                'collection_transactions' => $collections[$m]->volume ?? null,
            ];
        }

        return $months;
    }

    public function pageTrend(string $module, array $branches, int $year, array $filters): array
    {
        $bills = BillItem::forBranch($branches)->applyFilters($filters);
        $admissions = IpAdmission::forBranch($branches)->applyFilters($filters);
        $series = match ($module) {
            'surgery' => [$this->monthlyRows(Surgery::forBranch($branches)->applyFilters($filters),
                'surgery_date', $year, "COUNT(*) as surgeries,
                SUM(CASE WHEN status LIKE '%Completed%' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status LIKE '%Cancel%' THEN 1 ELSE 0 END) as cancelled,
                SUM(CASE WHEN surgery_category LIKE '%Major%' THEN 1 ELSE 0 END) as major")],
            'lab', 'radiology' => [$this->monthlyRows(
                app(DiagnosticAnalyticsService::class)->orders($module, $branches, $filters),
                'order_date', $year, "COUNT(*) as orders, SUM(CASE WHEN LOWER(status) = 'completed' THEN 1 ELSE 0 END) as completed")],
            'registration' => [$this->monthlyRows(
                app(PatientRegistrationAnalyticsService::class)->registrations($branches, $filters),
                'registration_date', $year, 'COUNT(*) as registrations')],
            'payments' => [$this->monthlyRows(CashierCollection::forBranch($branches)->applyFilters($filters),
                'collection_date', $year, 'SUM(paid_amount) as collections, COUNT(*) as collection_transactions')],
            'doctors' => [$this->monthlyRows($bills->netRevenue()->whereNotNull('treating_doctor')->where('treating_doctor', '<>', ''),
                'bill_date', $year, 'SUM(net_amount) as revenue, COUNT(DISTINCT treating_doctor) as doctors')],
            'pharmacy' => [$this->monthlyRows($bills->netRevenue()->where('service_type', 'Pharmacy'),
                'bill_date', $year, 'SUM(net_amount) as revenue, COUNT(*) as transactions')],
            'departments' => [
                $this->monthlyRows($bills->netRevenue(), 'bill_date', $year, 'SUM(net_amount) as revenue'),
                $this->monthlyRows($admissions, 'admission_date', $year, 'COUNT(*) as ip_admissions'),
            ],
            'patients', 'encounters' => [
                $module === 'encounters'
                    ? $this->monthlyRows(BillItem::opVisitRepresentatives($bills->whereYear('bill_date', $year)),
                        'bill_date', $year, 'COUNT(*) as op_visits')
                    : $this->monthlyOpVisits($bills, $year),
                $this->monthlyRows(clone $admissions, 'admission_date', $year, 'COUNT(*) as ip_admissions'),
                $this->monthlyRows($admissions, 'discharge_date', $year, 'COUNT(*) as ip_discharges'),
                $this->monthlyRows(ErAdmission::forBranch($branches)->applyFilters($filters),
                    'admission_date', $year, 'COUNT(*) as er_visits'),
            ],
            default => abort(404),
        };

        $months = [];
        foreach (range(1, 12) as $month) {
            $row = ['month' => $month, 'label' => Carbon::createFromDate($year, $month, 1)->format('M')];
            foreach ($series as $values) {
                if (isset($values[$month])) {
                    foreach ($values[$month]->toArray() as $key => $value) {
                        $row[$key] = in_array($key, ['revenue', 'collections'], true) ? (float) $value : (int) $value;
                    }
                }
            }
            $months[] = $row;
        }

        return $months;
    }

    private function monthlyOpVisits(Builder $bills, int $year): Collection
    {
        $visits = $this->monthlyQuery($bills->dashboardOpVisits(), 'bill_date', $year);
        return $visits->getConnection()->query()->fromSub($visits, 'visits')
            ->selectRaw('month, COUNT(*) as op_visits')->groupBy('month')->get()->keyBy('month');
    }

    private function monthlyRows(Builder $query, string $dateColumn, int $year, string $aggregates = 'COUNT(*) as volume'): Collection
    {
        return $this->monthlyQuery($query, $dateColumn, $year)
            ->selectRaw($aggregates)->groupBy('month')->get()->keyBy('month');
    }

    private function monthlyQuery(Builder $query, string $dateColumn, int $year): Builder
    {
        $month = $query->getConnection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%m', {$dateColumn}) AS INTEGER)"
            : "MONTH({$dateColumn})";

        return $query->where($dateColumn, '>=', "{$year}-01-01")
            ->where($dateColumn, '<', ($year + 1).'-01-01')
            ->selectRaw("{$month} as month");
    }

    // ─── Department revenue ───────────────────────────────────────────────────

    public function deptRevenue(string|array $branch, string $from, string $to, array $filters = []): Collection
    {
        $department = "COALESCE(NULLIF(TRIM(treating_department), ''), 'Unassigned')";

        return BillItem::selectRaw("{$department} as treating_department, SUM(net_amount) as revenue,
            COUNT(DISTINCT CASE WHEN status IN ('Sale', 'Active') THEN uhid END) as patients, COUNT(*) as transactions")
            ->forBranch($branch)
            ->applyFilters($filters)
            ->when($filters['exclude_ibr'] ?? false, fn ($bills) => $bills->withoutChromepetIbr())
            ->whereDate('bill_date', '>=', $from)->whereDate('bill_date', '<=', $to)
            ->netRevenue()
            ->groupByRaw($department)
            ->orderByDesc('revenue')
            ->get();
    }

    // ─── Payer mix ────────────────────────────────────────────────────────────

    public function payerMix(string|array $branch, string $from, string $to, array $filters = []): Collection
    {
        return CashierCollection::select(
            'payer_type',
            DB::raw('SUM(paid_amount) as revenue'),
            DB::raw('COUNT(DISTINCT uhid) as patients'),
            DB::raw('COUNT(*) as transactions')
        )
            ->forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('collection_date', '>=', $from)->whereDate('collection_date', '<=', $to)
            ->groupBy('payer_type')
            ->orderByDesc('revenue')
            ->get();
    }

    // ─── Patient mix ──────────────────────────────────────────────────────────

    public function patientMix(string|array $branch, string $from, string $to, array $filters = []): Collection
    {
        return BillItem::select(
            DB::raw('DATE(bill_date) as day'),
            DB::raw('COUNT(DISTINCT CASE WHEN patient_type = "OP" THEN COALESCE(NULLIF(visit_id, ""), uhid) END) as op'),
            DB::raw('COUNT(DISTINCT CASE WHEN patient_type = "IP" THEN COALESCE(NULLIF(visit_id, ""), uhid) END) as ip'),
            DB::raw('COUNT(DISTINCT CASE WHEN patient_type = "ER" THEN COALESCE(NULLIF(visit_id, ""), uhid) END) as er'),
            DB::raw('COUNT(DISTINCT CASE WHEN patient_type IS NULL THEN COALESCE(NULLIF(visit_id, ""), uhid) END) as pharmacy')
        )
            ->forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('bill_date', '>=', $from)->whereDate('bill_date', '<=', $to)
            ->saleStatus()
            ->groupBy('day')
            ->orderBy('day')
            ->get();
    }

    // ─── Branch comparison ────────────────────────────────────────────────────

    public function branchComparison(string $from, string $to, string|array $branches = 'all', array $filters = []): array
    {
        // Aggregate metrics across branches in three queries to reduce DB round-trips
        $billRows = BillItem::select(
            'branch',
            DB::raw('SUM(net_amount) as revenue'),
            DB::raw("COUNT(DISTINCT CASE WHEN status IN ('Sale', 'Active') THEN uhid END) as patients")
        )
            ->forBranch($branches)->applyFilters($filters)
            ->whereDate('bill_date', '>=', $from)->whereDate('bill_date', '<=', $to)
            ->netRevenue()
            ->groupBy('branch')
            ->get()
            ->keyBy('branch');

        $cashRows = CashierCollection::select(
            'branch',
            DB::raw('SUM(paid_amount) as collection')
        )
            ->forBranch($branches)->applyFilters($filters)
            ->whereDate('collection_date', '>=', $from)->whereDate('collection_date', '<=', $to)
            ->groupBy('branch')
            ->get()
            ->keyBy('branch');

        $surgRows = Surgery::select('branch', DB::raw('COUNT(*) as surgeries'))
            ->forBranch($branches)->applyFilters($filters)
            ->whereDate('surgery_date', '>=', $from)->whereDate('surgery_date', '<=', $to)
            ->groupBy('branch')
            ->get()
            ->keyBy('branch');

        $result = [];
        foreach (Branch::cases() as $branch) {
            $b = $branch->value;
            if ($branches !== 'all' && ! in_array($b, (array) $branches, true)) {
                continue;
            }
            $result[$b] = [
                'label' => $branch->label(),
                'revenue' => (float) ($billRows->get($b)?->revenue ?? 0),
                'collection' => (float) ($cashRows->get($b)?->collection ?? 0),
                'patients' => (int) ($billRows->get($b)?->patients ?? 0),
                'surgeries' => (int) ($surgRows->get($b)?->surgeries ?? 0),
            ];
        }

        return $result;
    }

    // ─── Doctor revenue ───────────────────────────────────────────────────────

    public function doctorRevenue(string|array $branch, string $from, string $to, array $filters = []): Collection
    {
        return BillItem::select(
            'treating_doctor',
            'treating_doctor_speciality',
            DB::raw('SUM(net_amount) as revenue'),
            DB::raw("COUNT(DISTINCT CASE WHEN status IN ('Sale', 'Active') THEN uhid END) as patients")
        )
            ->forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('bill_date', '>=', $from)->whereDate('bill_date', '<=', $to)
            ->netRevenue()
            ->whereNotNull('treating_doctor')
            ->where('treating_doctor', '!=', '')
            ->groupBy('treating_doctor', 'treating_doctor_speciality')
            ->orderByDesc('revenue')
            ->limit(20)
            ->get();
    }

    // ─── Surgeries ────────────────────────────────────────────────────────────

    public function surgeries(string|array $branch, string $from, string $to, array $filters = []): array
    {
        $base = Surgery::forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('surgery_date', '>=', $from)
            ->whereDate('surgery_date', '<=', $to);

        return [
            'total' => (clone $base)->count(),
            'by_category' => (clone $base)->select('surgery_category', DB::raw('COUNT(*) as count'))
                ->groupBy('surgery_category')->get(),
            'by_dept' => (clone $base)->select('surgery_department', DB::raw('COUNT(*) as count'))
                ->whereNotNull('surgery_department')
                ->groupBy('surgery_department')->orderByDesc('count')->limit(10)->get(),
            'by_surgeon' => (clone $base)->select('performing_surgeon', 'surgeon_speciality', DB::raw('COUNT(*) as count'))
                ->whereNotNull('performing_surgeon')
                ->groupBy('performing_surgeon', 'surgeon_speciality')->orderByDesc('count')->limit(10)->get(),
            'by_payer_type' => (clone $base)->select('payer_type', DB::raw('COUNT(*) as count'))
                ->groupBy('payer_type')->get(),
        ];
    }

    public function admissions(string|array $branch, string $from, string $to, array $filters = []): array
    {
        $base = IpAdmission::forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('admission_date', '>=', $from)
            ->whereDate('admission_date', '<=', $to);

        return [
            'total' => (clone $base)->count(),
            'by_dept' => (clone $base)->select(
                'treating_department as department',
                'treating_department as dept',
                DB::raw('COUNT(*) as count')
            )
                ->whereNotNull('treating_department')
                ->where('treating_department', '!=', '')
                ->groupBy('treating_department')
                ->orderByDesc('count')
                ->get(),
            'by_gender' => (clone $base)->select('gender', DB::raw('COUNT(*) as count'))
                ->groupBy('gender')->get(),
            'by_payer_type' => (clone $base)->select('payer_type', DB::raw('COUNT(*) as count'))
                ->whereNotNull('payer_type')->where('payer_type', '!=', '')
                ->groupBy('payer_type')->orderByDesc('count')->get(),
            'by_source' => (clone $base)->select('admission_source', DB::raw('COUNT(*) as count'))
                ->whereNotNull('admission_source')->where('admission_source', '!=', '')
                ->groupBy('admission_source')->orderByDesc('count')->get(),
        ];
    }

    public function ipDemographics(string|array $branch, string $from, string $to, array $filters = []): array
    {
        $base = IpAdmission::forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('admission_date', '>=', $from)
            ->whereDate('admission_date', '<=', $to);

        $summary = (clone $base)->selectRaw(
            'COUNT(*) as total, ROUND(AVG(actual_los), 2) as avg_los_days,
            COUNT(CASE WHEN mlc = 1 THEN 1 END) as mlc_count'
        )->first();

        return [
            'total' => (int) $summary->total,
            'avg_los_days' => $summary->avg_los_days === null ? null : (float) $summary->avg_los_days,
            'mlc_count' => (int) $summary->mlc_count,
            'by_age_group' => (clone $base)->select(
                DB::raw("CASE
                    WHEN TRIM(age) REGEXP '^[0-9]+ *M(, *[0-9]+ *D)?$|^[0-9]+ *D$' THEN '0-18'
                    WHEN age IS NULL OR TRIM(age) NOT REGEXP '^[0-9]+( *Y(, *[0-9]+ *[MD]){0,2})?$' THEN 'Unknown'
                    WHEN CAST(REGEXP_SUBSTR(TRIM(age), '^[0-9]+') AS UNSIGNED) <= 18 THEN '0-18'
                    WHEN CAST(REGEXP_SUBSTR(TRIM(age), '^[0-9]+') AS UNSIGNED) <= 40 THEN '19-40'
                    WHEN CAST(REGEXP_SUBSTR(TRIM(age), '^[0-9]+') AS UNSIGNED) <= 60 THEN '41-60'
                    ELSE '61+'
                END as label"),
                DB::raw('COUNT(*) as count')
            )->groupBy('label')->orderBy('label')->get(),
        ];
    }

    public function surgeryDetail(string|array $branch, string $from, string $to, array $filters = []): array
    {
        $base = Surgery::forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('surgery_date', '>=', $from)
            ->whereDate('surgery_date', '<=', $to);

        return $this->surgeries($branch, $from, $to, $filters) + [
            'by_speciality' => (clone $base)->select('surgeon_speciality', DB::raw('COUNT(*) as count'))
                ->groupBy('surgeon_speciality')->orderByDesc('count')->get(),
        ];
    }

    public function collectionReport(string|array $branch, string $from, string $to, array $filters = []): array
    {
        $base = CashierCollection::forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('collection_date', '>=', $from)
            ->whereDate('collection_date', '<=', $to);

        $total = (clone $base)->sum('paid_amount');

        return [
            'total' => $total,
            'total_collection' => $total,
            'by_payer' => (clone $base)->select('payer_type', DB::raw('SUM(paid_amount) as total'))
                ->groupBy('payer_type')->get(),
            'payment_modes' => (clone $base)->selectRaw("COALESCE(NULLIF(TRIM(payment_mode), ''), 'Unknown') as mode, SUM(paid_amount) as amount")
                ->groupBy('mode')->orderByDesc('amount')->get(),
            'by_patient_type' => (clone $base)->selectRaw("COALESCE(NULLIF(TRIM(patient_type), ''), 'Unknown') as patient_type_label, SUM(paid_amount) as amount, COUNT(*) as transactions")
                ->groupBy('patient_type_label')->orderByDesc('amount')->get()
                ->map(fn ($row) => ['patient_type' => $row->patient_type_label, 'amount' => $row->amount, 'transactions' => $row->transactions]),
            'by_category' => (clone $base)->selectRaw("COALESCE(NULLIF(TRIM(transaction_category), ''), 'Unknown') as category, SUM(paid_amount) as amount")
                ->groupBy('category')->orderByDesc('amount')->get(),
            'daily_trend' => (clone $base)->selectRaw('DATE(collection_date) as day, SUM(paid_amount) as amount')
                ->groupBy('day')->orderBy('day')->get(),
        ];
    }

    public function serviceRevenue(string|array $branch, string $from, string $to, array $filters = []): array
    {
        $base = BillItem::forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('bill_date', '>=', $from)
            ->whereDate('bill_date', '<=', $to)
            ->netRevenue();

        $total = (clone $base)->sum('net_amount');
        $byService = (clone $base)->selectRaw('service_type, SUM(net_amount) as total, COUNT(*) as transactions')
            ->groupBy('service_type')->orderByDesc('total')->get();

        return [
            'total' => $total,
            'total_revenue' => $total,
            'total_discount' => (clone $base)->sum('discount_amount'),
            'total_transactions' => $byService->sum('transactions'),
            'by_service' => $byService,
            'by_service_type' => $byService->map(fn ($row) => ['service_type' => $row->service_type ?: 'Unknown', 'revenue' => $row->total, 'transactions' => $row->transactions]),
            'by_patient_type' => (clone $base)->selectRaw('patient_type, SUM(net_amount) as revenue')
                ->groupBy('patient_type')->orderByDesc('revenue')->get(),
            'by_payer_type' => (clone $base)->selectRaw('payer_type, SUM(net_amount) as revenue')
                ->groupBy('payer_type')->orderByDesc('revenue')->get(),
            'by_department' => (clone $base)->selectRaw("COALESCE(NULLIF(TRIM(treating_department), ''), 'Unassigned') as department, SUM(net_amount) as revenue")
                ->groupBy('department')->orderByDesc('revenue')->get(),
            'top_items' => (clone $base)->selectRaw('service_item_name, service_type, SUM(net_amount) as revenue, SUM(quantity) as qty, COUNT(*) as transactions')
                ->whereNotNull('service_item_name')->where('service_item_name', '!=', '')
                ->groupBy('service_item_name', 'service_type')->orderByDesc('revenue')->limit(12)->get(),
        ];
    }

    public function doctorPerformance(string|array $branch, string $from, string $to, array $filters = []): array
    {
        $base = BillItem::forBranch($branch)
            ->applyFilters($filters)
            ->when($filters['exclude_ibr'] ?? false, fn ($bills) => $bills->withoutChromepetIbr())
            ->whereDate('bill_date', '>=', $from)
            ->whereDate('bill_date', '<=', $to)
            ->netRevenue()
            ->whereNotNull('treating_doctor')
            ->where('treating_doctor', '!=', '');

        $doctors = (clone $base)
            ->select(
                'treating_doctor as doctor',
                DB::raw('MAX(treating_doctor_speciality) as speciality'),
                DB::raw('SUM(net_amount) as total_revenue'),
                DB::raw("COUNT(DISTINCT CASE WHEN status IN ('Sale', 'Active') THEN uhid END) as unique_patients"),
                DB::raw("COUNT(DISTINCT CASE WHEN status IN ('Sale', 'Active') THEN COALESCE(NULLIF(visit_id, ''), uhid) END) as visit_count"),
                DB::raw("SUM(CASE WHEN service_type <> 'Pharmacy' AND patient_type = 'OP' THEN net_amount ELSE 0 END) as op_revenue"),
                DB::raw("SUM(CASE WHEN service_type <> 'Pharmacy' AND patient_type = 'IP' THEN net_amount ELSE 0 END) as ip_revenue"),
                DB::raw("SUM(CASE WHEN service_type <> 'Pharmacy' AND patient_type = 'ER' THEN net_amount ELSE 0 END) as er_revenue"),
                DB::raw('SUM(discount_amount) as total_discount'),
            )
            ->groupBy('treating_doctor')
            ->orderByDesc('total_revenue')
            ->get();

        $ipStats = IpAdmission::forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('admission_date', '>=', $from)
            ->whereDate('admission_date', '<=', $to)
            ->whereNotNull('treating_doctor')
            ->select(
                'treating_doctor as doctor',
                DB::raw('COUNT(DISTINCT admission_no) as ip_admissions'),
                DB::raw('AVG(actual_los) as avg_los'),
            )
            ->groupBy('treating_doctor')
            ->get()
            ->keyBy('doctor');

        $surgeryStats = Surgery::forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('surgery_date', '>=', $from)
            ->whereDate('surgery_date', '<=', $to)
            ->whereNotNull('performing_surgeon')
            ->select('performing_surgeon as doctor', DB::raw('COUNT(*) as surgeries'))
            ->groupBy('performing_surgeon')
            ->get()
            ->keyBy('doctor');

        $doctorRows = $doctors->map(function ($doctor) use ($ipStats, $surgeryStats): array {
            $ip = $ipStats->get($doctor->doctor);
            $surgery = $surgeryStats->get($doctor->doctor);

            return [
                'doctor' => $doctor->doctor,
                'speciality' => $doctor->speciality,
                'total_revenue' => (float) $doctor->total_revenue,
                'unique_patients' => (int) $doctor->unique_patients,
                'visit_count' => (int) $doctor->visit_count,
                'op_revenue' => (float) $doctor->op_revenue,
                'ip_revenue' => (float) $doctor->ip_revenue,
                'er_revenue' => (float) $doctor->er_revenue,
                'total_discount' => (float) $doctor->total_discount,
                'ip_admissions' => (int) ($ip?->ip_admissions ?? 0),
                'avg_los' => $ip?->avg_los !== null ? (float) $ip->avg_los : null,
                'surgeries' => (int) ($surgery?->surgeries ?? 0),
            ];
        })->values();

        $bySpeciality = $doctorRows
            ->groupBy(fn (array $doctor) => $doctor['speciality'] ?: 'Unspecified')
            ->map(fn ($rows, string $speciality) => [
                'speciality' => $speciality,
                'revenue' => $rows->sum('total_revenue'),
                'doctors' => $rows->count(),
            ])
            ->sortByDesc('revenue')
            ->values();

        return [
            'total_revenue' => $doctorRows->sum('total_revenue'),
            'doctors' => $doctorRows->all(),
            'by_speciality' => $bySpeciality->all(),
        ];
    }

    public function opMetrics(string|array $branch, string $from, string $to, array $filters = []): array
    {
        $bills = BillItem::forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('bill_date', '>=', $from)
            ->whereDate('bill_date', '<=', $to);

        $base = (clone $bills)->saleStatus();
        $op = (clone $base)->where('patient_type', 'OP');
        $opRevenue = $bills->where('patient_type', 'OP')->where('service_type', '<>', 'Pharmacy')->netRevenue();
        $visits = self::OP_VISIT_COUNT;
        $groupVisits = static fn (string $field, string $alias) => (clone $op)
            ->selectRaw("{$field} as {$alias}, {$visits} as visits")
            ->whereNotNull($field)->where($field, '!=', '')
            ->groupBy($field)->orderByDesc('visits')->limit(10)->get();

        return [
            'op_count' => (clone $op)->count(),
            'ip_count' => (clone $base)->where('patient_type', 'IP')->count(),
            'patients' => (clone $base)->distinct('uhid')->count('uhid'),
            'total_visits' => (clone $op)->selectRaw("{$visits} as visits")->first()->visits,
            'unique_patients' => (clone $op)->where('uhid', '!=', '')->distinct('uhid')->count('uhid'),
            'total_revenue' => (clone $opRevenue)->sum('net_amount'),
            'total_discount' => $opRevenue->sum('discount_amount'),
            'top_doctors' => $groupVisits('treating_doctor', 'doctor'),
            'by_dept' => $groupVisits('treating_department', 'dept'),
            'by_gender' => $groupVisits('gender', 'gender'),
            'by_payer_type' => $groupVisits('payer_type', 'payer_type'),
        ];
    }
}
