<?php

namespace App\Services;

use App\Models\BillItem;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class PatientRegistrationAnalyticsService
{
    public function overview(array $branches, string $from, string $to, array $filters): array
    {
        $tenant = TenantContext::id();
        abort_unless($tenant, 403);
        $latest = DB::table('patient_registrations')->where('tenant_id', $tenant)
            ->whereIn('branch', $branches)->whereNull('deleted_at')
            ->groupBy('branch', 'uhid')->selectRaw('MAX(id)');
        $query = DB::table('patient_registrations')->whereIn('id', $latest)
            ->whereBetween('registration_date', [$from, $to]);
        foreach (['departments' => 'department', 'genders' => 'gender', 'payers' => 'payer_name', 'referral_source' => 'lead_source'] as $key => $column) {
            if (!empty($filters[$key])) {
                $query->whereIn($column, $filters[$key]);
            }
        }

        $summary = (clone $query)->selectRaw("
            COUNT(*) AS total,
            SUM(CASE WHEN LOWER(status) = 'active' THEN 1 ELSE 0 END) AS active,
            SUM(CASE WHEN LOWER(status) = 'deactivated' THEN 1 ELSE 0 END) AS deactivated,
            SUM(CASE WHEN LOWER(registration_fee) = 'yes' THEN 1 ELSE 0 END) AS fee_yes,
            SUM(CASE WHEN LOWER(registration_fee) = 'no' THEN 1 ELSE 0 END) AS fee_no,
            SUM(CASE WHEN LOWER(lead_source) = 'self' THEN 1 ELSE 0 END) AS self,
            COUNT(DISTINCT registered_by) AS staff,
            COUNT(DISTINCT postal_code) AS postal_codes,
            SUM(has_mobile) AS mobile,
            SUM(has_email) AS email,
            SUM(has_whatsapp) AS whatsapp,
            SUM(abha_linked) AS abha_linked,
            SUM(CASE WHEN LOWER(dnd) = 'yes' THEN 1 ELSE 0 END) AS dnd
        ")->first();
        $kpis = array_map(fn ($value) => (int) $value, (array) $summary);
        $days = CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1;
        $kpis['daily_average'] = round($kpis['total'] / $days, 1);
        $kpis['fee_rate'] = $kpis['fee_yes'] + $kpis['fee_no'] > 0
            ? round(100 * $kpis['fee_yes'] / ($kpis['fee_yes'] + $kpis['fee_no']), 1) : null;

        $daily = (clone $query)->selectRaw('registration_date AS date, COUNT(*) AS count')
            ->groupBy('registration_date')->orderBy('registration_date')->get()->keyBy('date');
        $trend = [];
        for ($day = CarbonImmutable::parse($from); $day->lte(CarbonImmutable::parse($to)); $day = $day->addDay()) {
            $date = $day->toDateString();
            $trend[] = ['date' => $date, 'count' => (int) ($daily->get($date)->count ?? 0)];
        }
        $kpis['peak_day'] = collect($trend)->sortByDesc('count')->first();

        $hours = (clone $query)->selectRaw('HOUR(registered_at) AS hour, COUNT(*) AS count')
            ->groupBy('hour')->get()->keyBy('hour');
        $hourly = [];
        foreach (range(0, 23) as $hour) {
            $hourly[] = ['hour' => $hour, 'count' => (int) ($hours->get($hour)->count ?? 0)];
        }
        $kpis['peak_hour'] = collect($hourly)->sortByDesc('count')->first();

        $groups = [];
        foreach (['gender', 'status', 'registration_type', 'marital_status', 'nationality', 'city', 'state', 'country',
            'postal_code', 'payer_type', 'payer_name', 'payer_group', 'lead_source', 'lead_source_name',
            'referral_type', 'registered_by', 'department', 'sub_department', 'branch'] as $column) {
            $groups[$column] = $this->distribution($query, $column);
        }
        $age = "CASE WHEN age_years IS NULL THEN 'Unknown' WHEN age_years <= 18 THEN '0-18'
            WHEN age_years <= 40 THEN '19-40' WHEN age_years <= 60 THEN '41-60' ELSE '61+' END";
        $groups['age'] = $this->distribution($query, $age);
        $heatmap = (clone $query)->selectRaw('DAYOFWEEK(registered_at) - 1 AS weekday, HOUR(registered_at) AS hour, COUNT(*) AS count')
            ->groupBy('weekday', 'hour')->get();

        return [
            'kpis' => $kpis, 'trend' => $trend, 'hourly' => $hourly, 'heatmap' => $heatmap,
            'groups' => $groups,
            'conversion' => $this->conversion($query, $branches, $from, $to, $filters['departments'] ?? [], $kpis['total']),
        ];
    }

    private function distribution(Builder $query, string $expression): array
    {
        return (clone $query)->selectRaw("COALESCE(NULLIF(($expression), ''), 'Unknown') AS label, COUNT(*) AS count")
            ->groupBy('label')->orderByDesc('count')->orderBy('label')->get()
            ->map(fn ($row) => ['label' => $row->label, 'count' => (int) $row->count])->all();
    }

    private function conversion(Builder $registrations, array $branches, string $from, string $to, array $departments, int $total): array
    {
        $cohort = (clone $registrations)->selectRaw('branch AS cohort_branch, uhid AS cohort_uhid, registration_date AS registration_day,
            COALESCE(NULLIF(lead_source, \'\'), \'Unknown\') AS lead_channel');

        $sources = [
            'op' => ['bill_items', 'bill_date', 'treating_department'],
            'ip' => ['ip_admissions', 'admission_date', 'treating_department'],
            'er' => ['er_admissions', 'admission_date', 'treating_department'],
            'surgery' => ['surgeries', 'surgery_date', 'surgery_department'],
            'lab' => ['lab_orders', 'order_date', 'department'],
            'radiology' => ['radiology_orders', 'order_date', 'department'],
        ];
        $metrics = [];
        $bills = null;
        foreach ($sources as $key => [$table, $date, $department]) {
            $source = DB::table($table)->where('tenant_id', TenantContext::id())
                ->whereIn('branch', $branches)->whereBetween($date, [$from, $to])->whereNull('deleted_at');
            if ($departments) {
                $source->whereIn($department, $departments);
            }
            $available = (clone $source)->exists();
            if (in_array($key, ['lab', 'radiology'], true)) {
                $latest = (clone $source)->groupBy('branch', 'identity')->selectRaw('MAX(id)');
                $source->whereIn('id', $latest);
            }
            $matched = $source->joinSub(clone $cohort, 'cohort', function ($join) use ($table, $date) {
                $join->on("$table.branch", '=', 'cohort_branch')
                    ->on("$table.uhid", '=', 'cohort_uhid')
                    ->on("$table.$date", '>=', 'registration_day');
            });
            if ($key === 'op') {
                $bills = clone $matched;
                $matched->where('patient_type', 'OP')->whereIn('status', ['Sale', 'Active'])
                    ->where('service_type', '<>', 'Pharmacy');
            } elseif ($key === 'surgery') {
                $matched->where('status', 'like', '%Completed%');
            } else {
                $matched->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'not like', '%Cancel%'));
            }
            $count = $available ? (int) (clone $matched)->selectRaw('COUNT(DISTINCT cohort_branch, cohort_uhid) AS patients')->first()->patients : null;
            $metrics[$key] = ['available' => $available, 'patients' => $count,
                'rate' => $count !== null && $total ? round(100 * $count / $total, 1) : null];
        }

        $revenue = null;
        $repeat = null;
        $channels = [];
        if ($bills && $metrics['op']['available']) {
            $sales = (clone $bills)->whereIn('status', ['Sale', 'Active', 'Refund']);
            $revenue = round((float) $sales->sum('net_amount'), 2);
            $channels = (clone $sales)->selectRaw('lead_channel AS label, COUNT(DISTINCT cohort_branch, cohort_uhid) AS patients, SUM(net_amount) AS revenue')
                ->groupBy('lead_channel')->orderByDesc('revenue')->get();
            $visits = (clone $bills)->whereIn('status', ['Sale', 'Active'])->where('patient_type', 'OP')
                ->where('service_type', '<>', 'Pharmacy')->whereNotNull('visit_id')->where('visit_id', '<>', '')
                ->groupBy('cohort_branch', 'cohort_uhid')->havingRaw('COUNT(DISTINCT visit_id) >= 2')
                ->select('cohort_branch', 'cohort_uhid');
            $repeat = DB::query()->fromSub($visits, 'repeat_visits')->count();
        }
        return ['metrics' => $metrics, 'revenue' => $revenue,
            'revenue_per_registration' => $revenue !== null && $total ? round($revenue / $total, 2) : null,
            'repeat_op_patients' => $repeat, 'lead_revenue' => $channels];
    }
}
