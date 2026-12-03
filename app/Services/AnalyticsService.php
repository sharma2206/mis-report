<?php

namespace App\Services;

use App\Enums\Branch;
use App\Models\BillItem;
use App\Models\CashierCollection;
use App\Models\IpAdmission;
use App\Models\Surgery;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AnalyticsService
{
    // ─── Daily trend ─────────────────────────────────────────────────────────

    public function dailyTrend(string|array $branch, string $from, string $to, array $filters = []): Collection
    {
        return BillItem::select(
            DB::raw('DATE(bill_date) as day'),
            DB::raw('SUM(net_amount) as revenue'),
            DB::raw('SUM(CASE WHEN patient_type = "OP" THEN net_amount ELSE 0 END) as op_revenue'),
            DB::raw('SUM(CASE WHEN patient_type = "IP" THEN net_amount ELSE 0 END) as ip_revenue'),
            DB::raw('SUM(CASE WHEN patient_type = "ER" THEN net_amount ELSE 0 END) as er_revenue'),
            DB::raw('SUM(CASE WHEN patient_type IS NULL THEN net_amount ELSE 0 END) as ph_revenue')
        )
            ->forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('bill_date', '>=', $from)->whereDate('bill_date', '<=', $to)
            ->saleStatus()
            ->groupBy('day')
            ->orderBy('day')
            ->get();
    }

    // ─── Monthly trend ────────────────────────────────────────────────────────

    public function monthlyTrend(string|array $branch, int $year, array $filters = []): array
    {
        $rows = BillItem::select(
            DB::raw('MONTH(bill_date) as month'),
            DB::raw('SUM(net_amount) as revenue'),
            DB::raw('COUNT(DISTINCT uhid) as patients')
        )
            ->forBranch($branch)
            ->applyFilters($filters)
            ->whereYear('bill_date', $year)
            ->saleStatus()
            ->groupBy('month')
            ->orderBy('month')
            ->get()
            ->keyBy('month');

        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[] = [
                'month' => $m,
                'label' => Carbon::createFromDate($year, $m, 1)->format('M'),
                'revenue' => (float) ($rows[$m]->revenue ?? 0),
                'patients' => (int) ($rows[$m]->patients ?? 0),
            ];
        }

        return $months;
    }

    // ─── Department revenue ───────────────────────────────────────────────────

    public function deptRevenue(string|array $branch, string $from, string $to, array $filters = []): Collection
    {
        return BillItem::select(
            'treating_department',
            DB::raw('SUM(net_amount) as revenue'),
            DB::raw('COUNT(DISTINCT uhid) as patients'),
            DB::raw('COUNT(*) as transactions')
        )
            ->forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('bill_date', '>=', $from)->whereDate('bill_date', '<=', $to)
            ->saleStatus()
            ->whereNotNull('treating_department')
            ->where('treating_department', '!=', '')
            ->groupBy('treating_department')
            ->orderByDesc('revenue')
            ->limit(20)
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

    public function branchComparison(string $from, string $to): array
    {
        // Aggregate metrics across branches in three queries to reduce DB round-trips
        $billRows = BillItem::select(
            'branch',
            DB::raw('SUM(net_amount) as revenue'),
            DB::raw('COUNT(DISTINCT uhid) as patients')
        )
            ->whereDate('bill_date', '>=', $from)->whereDate('bill_date', '<=', $to)
            ->saleStatus()
            ->groupBy('branch')
            ->get()
            ->keyBy('branch');

        $cashRows = CashierCollection::select(
            'branch',
            DB::raw('SUM(paid_amount) as collection')
        )
            ->whereDate('collection_date', '>=', $from)->whereDate('collection_date', '<=', $to)
            ->groupBy('branch')
            ->get()
            ->keyBy('branch');

        $surgRows = Surgery::select('branch', DB::raw('COUNT(*) as surgeries'))
            ->whereDate('surgery_date', '>=', $from)->whereDate('surgery_date', '<=', $to)
            ->groupBy('branch')
            ->get()
            ->keyBy('branch');

        $result = [];
        foreach (Branch::cases() as $branch) {
            $b = $branch->value;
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
            DB::raw('COUNT(DISTINCT uhid) as patients')
        )
            ->forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('bill_date', '>=', $from)->whereDate('bill_date', '<=', $to)
            ->saleStatus()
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
        ];
    }

    public function ipDemographics(string|array $branch, string $from, string $to, array $filters = []): array
    {
        $base = IpAdmission::forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('admission_date', '>=', $from)
            ->whereDate('admission_date', '<=', $to);

        return [
            'total' => (clone $base)->count(),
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
            'by_patient_type' => (clone $base)->selectRaw("COALESCE(NULLIF(TRIM(patient_type), ''), 'Unknown') as patient_type_label, SUM(paid_amount) as amount")
                ->groupBy('patient_type_label')->orderByDesc('amount')->get()
                ->map(fn ($row) => ['patient_type' => $row->patient_type_label, 'amount' => $row->amount]),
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
            ->saleStatus();

        $total = (clone $base)->sum('net_amount');
        $byService = (clone $base)->select('service_type', DB::raw('SUM(net_amount) as total'))
            ->groupBy('service_type')->orderByDesc('total')->get();

        return [
            'total' => $total,
            'total_revenue' => $total,
            'total_discount' => (clone $base)->sum('discount_amount'),
            'by_service' => $byService,
            'by_service_type' => $byService->map(fn ($row) => ['service_type' => $row->service_type ?: 'Unknown', 'revenue' => $row->total]),
            'by_patient_type' => (clone $base)->selectRaw('patient_type, SUM(net_amount) as revenue')
                ->groupBy('patient_type')->orderByDesc('revenue')->get(),
            'by_department' => (clone $base)->selectRaw('treating_department as department, SUM(net_amount) as revenue')
                ->whereNotNull('treating_department')->where('treating_department', '!=', '')
                ->groupBy('treating_department')->orderByDesc('revenue')->get(),
            'top_items' => (clone $base)->selectRaw('service_item_name, service_type, SUM(net_amount) as revenue, SUM(quantity) as qty')
                ->whereNotNull('service_item_name')->where('service_item_name', '!=', '')
                ->groupBy('service_item_name', 'service_type')->orderByDesc('revenue')->limit(12)->get(),
        ];
    }

    public function doctorPerformance(string|array $branch, string $from, string $to, array $filters = []): array
    {
        $base = BillItem::forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('bill_date', '>=', $from)
            ->whereDate('bill_date', '<=', $to)
            ->saleStatus()
            ->whereNotNull('treating_doctor')
            ->where('treating_doctor', '!=', '');

        $doctors = (clone $base)
            ->select(
                'treating_doctor as doctor',
                DB::raw('MAX(treating_doctor_speciality) as speciality'),
                DB::raw('SUM(net_amount) as total_revenue'),
                DB::raw('COUNT(DISTINCT uhid) as unique_patients'),
                DB::raw("COUNT(DISTINCT COALESCE(NULLIF(visit_id, ''), uhid)) as visit_count"),
                DB::raw("SUM(CASE WHEN patient_type = 'OP' THEN net_amount ELSE 0 END) as op_revenue"),
                DB::raw("SUM(CASE WHEN patient_type = 'IP' THEN net_amount ELSE 0 END) as ip_revenue"),
                DB::raw("SUM(CASE WHEN patient_type = 'ER' THEN net_amount ELSE 0 END) as er_revenue"),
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
        $base = BillItem::forBranch($branch)
            ->applyFilters($filters)
            ->whereDate('bill_date', '>=', $from)
            ->whereDate('bill_date', '<=', $to)
            ->saleStatus();

        $op = (clone $base)->where('patient_type', 'OP');
        $visits = "COUNT(DISTINCT branch, COALESCE(NULLIF(TRIM(visit_id), ''), NULLIF(TRIM(uhid), '')))";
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
            'total_revenue' => (clone $op)->sum('net_amount'),
            'total_discount' => (clone $op)->sum('discount_amount'),
            'top_doctors' => $groupVisits('treating_doctor', 'doctor'),
            'by_dept' => $groupVisits('treating_department', 'dept'),
            'by_gender' => $groupVisits('gender', 'gender'),
            'by_payer_type' => $groupVisits('payer_type', 'payer_type'),
        ];
    }
}
