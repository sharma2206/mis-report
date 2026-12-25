<?php

namespace App\Services;

use App\Models\BillItem;
use App\Models\ErAdmission;
use App\Models\IpAdmission;
use App\Models\LabOrder;
use App\Models\PatientRegistration;
use App\Models\RadiologyOrder;
use App\Models\Surgery;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

class PatientRegistrationAnalyticsService
{
    private const GROUP_COLUMNS = [
        'gender',
        'status',
        'registration_type',
        'marital_status',
        'nationality',
        'city',
        'state',
        'country',
        'postal_code',
        'payer_type',
        'payer_name',
        'payer_group',
        'lead_source',
        'lead_source_name',
        'referral_type',
        'registered_by',
        'department',
        'sub_department',
        'branch',
    ];

    public function overview(array $branches, string $from, string $to, array $filters, bool $includeRevenue = true): array
    {
        abort_unless(TenantContext::id(), 403);
        abort_if($from > $to, 422, 'The end date must be on or after the start date.');
        $query = $this->registrations($branches, $filters)->whereBetween('registration_date', [$from, $to]);

        $kpis = array_fill_keys([
            'total',
            'active',
            'deactivated',
            'fee_yes',
            'fee_no',
            'self',
            'staff',
            'postal_codes',
            'mobile',
            'email',
            'whatsapp',
            'abha_linked',
            'dnd'
        ], 0);
        $groups = array_fill_keys([...self::GROUP_COLUMNS, 'age'], []);
        $daily = $heatmap = $staff = $postalCodes = [];
        $hours = array_fill(0, 24, 0);
        $columns = [
            'id',
            'registration_date',
            'registered_at',
            'age_years',
            'registration_fee',
            'has_mobile',
            'has_email',
            'has_whatsapp',
            'abha_linked',
            'dnd',
            ...self::GROUP_COLUMNS
        ];

        // Read the selected cohort once, in bounded batches, without model hydration.
        foreach ((clone $query)->select($columns)->toBase()->lazyById(5000) as $row) {
            $kpis['total']++;
            $status = strtolower((string) $row->status);
            $fee = strtolower((string) $row->registration_fee);
            $kpis['active'] += (int) ($status === 'active');
            $kpis['deactivated'] += (int) ($status === 'deactivated');
            $kpis['fee_yes'] += (int) ($fee === 'yes');
            $kpis['fee_no'] += (int) ($fee === 'no');
            $kpis['self'] += (int) (strtolower((string) $row->lead_source) === 'self');
            $kpis['mobile'] += (int) $row->has_mobile;
            $kpis['email'] += (int) $row->has_email;
            $kpis['whatsapp'] += (int) $row->has_whatsapp;
            $kpis['abha_linked'] += (int) $row->abha_linked;
            $kpis['dnd'] += (int) (strtolower((string) $row->dnd) === 'yes');

            if ($row->registered_by !== null) {
                $staff[mb_strtolower($row->registered_by)] = true;
            }
            if ($row->postal_code !== null) {
                $postalCodes[mb_strtolower($row->postal_code)] = true;
            }

            $date = $row->registration_date;
            $daily[$date] = ($daily[$date] ?? 0) + 1;
            $registered = CarbonImmutable::parse($row->registered_at);
            $hour = $registered->hour;
            $weekday = $registered->dayOfWeek;
            $hours[$hour]++;
            $heatmap[$weekday][$hour] = ($heatmap[$weekday][$hour] ?? 0) + 1;

            foreach (self::GROUP_COLUMNS as $column) {
                $this->incrementGroup($groups[$column], $row->$column);
            }
            $age = match (true) {
                $row->age_years === null => 'Unknown',
                $row->age_years <= 18 => '0-18',
                $row->age_years <= 40 => '19-40',
                $row->age_years <= 60 => '41-60',
                default => '61+',
            };
            $this->incrementGroup($groups['age'], $age);
        }

        $kpis['staff'] = count($staff);
        $kpis['postal_codes'] = count($postalCodes);
        $start = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);
        $days = $start->diffInDays($end) + 1;
        $kpis['daily_average'] = round($kpis['total'] / $days, 1);
        $kpis['fee_rate'] = $kpis['fee_yes'] + $kpis['fee_no'] > 0
            ? round(100 * $kpis['fee_yes'] / ($kpis['fee_yes'] + $kpis['fee_no']), 1) : null;

        $trend = [];
        if ($days <= 366) {
            for ($day = $start; $day->lte($end); $day = $day->addDay()) {
                $date = $day->toDateString();
                $trend[] = ['date' => $date, 'count' => $daily[$date] ?? 0];
            }
        } else {
            // Avoid creating an unbounded list of empty dates for historical ranges.
            ksort($daily);
            foreach ($daily as $date => $count) {
                $trend[] = compact('date', 'count');
            }
        }
        $kpis['peak_day'] = collect($trend)->sortByDesc('count')->first();
        $hourly = [];
        foreach ($hours as $hour => $count) {
            $hourly[] = ['hour' => $hour, 'count' => $count];
        }
        $kpis['peak_hour'] = collect($hourly)->sortByDesc('count')->first();

        $heatmapRows = [];
        ksort($heatmap);
        foreach ($heatmap as $weekday => $counts) {
            ksort($counts);
            foreach ($counts as $hour => $count) {
                $heatmapRows[] = compact('weekday', 'hour', 'count');
            }
        }
        foreach ($groups as &$group) {
            $group = collect($group)->sortBy([['count', 'desc'], ['label', 'asc']])->values()->all();
        }
        unset($group);

        return [
            'kpis' => $kpis,
            'trend' => $trend,
            'hourly' => $hourly,
            'heatmap' => $heatmapRows,
            'groups' => $groups,
            'conversion' => $this->conversion($query, $branches, $from, $to, $filters['departments'] ?? [], $kpis['total'], $includeRevenue),
        ];
    }

    public function registrations(array $branches, array $filters): Builder
    {
        abort_unless(TenantContext::id(), 403);
        $query = PatientRegistration::query()->whereIn('branch', $branches)
            ->latestReportVersion();
        foreach (['departments' => 'department', 'genders' => 'gender', 'payers' => 'payer_name', 'referral_source' => 'lead_source'] as $key => $column) {
            if (!empty($filters[$key])) {
                $query->whereIn($column, $filters[$key]);
            }
        }

        return $query;
    }

    private function incrementGroup(array &$group, ?string $value): void
    {
        $label = $value === null || $value === '' ? 'Unknown' : $value;
        $key = mb_strtolower($label);
        $group[$key] ??= ['label' => $label, 'count' => 0];
        $group[$key]['count']++;
    }

    private function conversion(Builder $registrations, array $branches, string $from, string $to, array $departments, int $total, bool $includeRevenue): array
    {
        $cohort = (clone $registrations)->select([
            'branch as cohort_branch',
            'uhid as cohort_uhid',
            'registration_date as registration_day',
            'lead_source as lead_channel',
        ]);
        $sources = [
            'op' => [BillItem::class, 'bill_date', 'treating_department'],
            'ip' => [IpAdmission::class, 'admission_date', 'treating_department'],
            'er' => [ErAdmission::class, 'admission_date', 'treating_department'],
            'surgery' => [Surgery::class, 'surgery_date', 'surgery_department'],
            'lab' => [LabOrder::class, 'order_date', 'department'],
            'radiology' => [RadiologyOrder::class, 'order_date', 'department'],
        ];
        $metrics = [];
        $billing = ['revenue' => null, 'repeat_op_patients' => null, 'lead_revenue' => [], 'op_patients' => null];
        foreach ($sources as $key => [$model, $date, $department]) {
            $source = $model::query()->whereIn('branch', $branches)->whereBetween($date, [$from, $to]);
            if ($departments) {
                $source->whereIn($department, $departments);
            }
            $available = (clone $source)->exists();
            $count = null;
            if ($available && $total === 0) {
                $count = 0;
                if ($key === 'op') {
                    $billing = [
                        'revenue' => $includeRevenue ? 0 : null,
                        'repeat_op_patients' => 0,
                        'lead_revenue' => [],
                        'op_patients' => 0
                    ];
                }
            } elseif ($available) {
                if (in_array($key, ['lab', 'radiology'], true)) {
                    $source->latestReportVersion();
                }
                $table = $source->getModel()->getTable();
                $matched = $source->joinSub(clone $cohort, 'cohort', function (JoinClause $join) use ($table, $date) {
                    $join->on($table . '.branch', '=', 'cohort_branch')
                        ->on($table . '.uhid', '=', 'cohort_uhid')
                        ->on($table . '.' . $date, '>=', 'registration_day');
                });
                if ($key === 'op') {
                    $billing = $this->billingMetrics($matched, $includeRevenue);
                    $count = $billing['op_patients'];
                } else {
                    if ($key === 'surgery') {
                        $matched->where('status', 'like', '%Completed%');
                    } else {
                        $matched->where(fn($q) => $q->whereNull('status')->orWhere('status', 'not like', '%Cancel%'));
                    }
                    $count = $matched->distinct()->count(['cohort_branch', 'cohort_uhid']);
                }
            }
            $metrics[$key] = [
                'available' => $available,
                'patients' => $count,
                'rate' => $count !== null && $total ? round(100 * $count / $total, 1) : null
            ];
        }

        return [
            'metrics' => $metrics,
            'revenue' => $billing['revenue'],
            'revenue_per_registration' => $billing['revenue'] !== null && $total ? round($billing['revenue'] / $total, 2) : null,
            'repeat_op_patients' => $billing['repeat_op_patients'],
            'lead_revenue' => $billing['lead_revenue']
        ];
    }

    private function billingMetrics(Builder $matched, bool $includeRevenue): array
    {
        $cents = 0;
        $channels = $billedPatients = $opPatients = $firstVisits = $repeatPatients = [];
        $columns = ['bill_items.id', 'cohort_branch', 'cohort_uhid', 'patient_type', 'service_type', 'status', 'visit_id'];
        if ($includeRevenue) {
            $columns = [...$columns, 'lead_channel', 'net_amount'];
        }
        $rows = $matched->netRevenue()->select($columns)->toBase()->lazyById(10000, 'bill_items.id', 'id');

        // Aggregate matched billing lines once, using integer cents and bounded batches.
        foreach ($rows as $row) {
            $patient = mb_strtolower($row->cohort_branch) . '|' . mb_strtolower($row->cohort_uhid);
            if ($includeRevenue) {
                $label = $row->lead_channel === null || $row->lead_channel === '' ? 'Unknown' : $row->lead_channel;
                $channel = mb_strtolower($label);
                $amount = (int) round((float) $row->net_amount * 100);
                $cents += $amount;
                $channels[$channel] ??= ['label' => $label, 'patients' => 0, 'revenue' => 0];
                $channels[$channel]['revenue'] += $amount;
                if (!isset($billedPatients[$patient])) {
                    $billedPatients[$patient] = true;
                    $channels[$channel]['patients']++;
                }
            }

            if (
                strtolower((string) $row->patient_type) !== 'op' || $row->service_type === null
                || strtolower($row->service_type) === 'pharmacy' || !in_array(strtolower($row->status), ['sale', 'active'], true)
            ) {
                continue;
            }
            $opPatients[$patient] = true;
            if ($row->visit_id !== null && $row->visit_id !== '') {
                $visit = mb_strtolower($row->visit_id);
                $firstVisits[$patient] ??= $visit;
                if ($firstVisits[$patient] !== $visit) {
                    $repeatPatients[$patient] = true;
                }
            }
        }
        foreach ($channels as &$channel) {
            $channel['revenue'] /= 100;
        }
        unset($channel);

        return [
            'revenue' => $includeRevenue ? $cents / 100 : null,
            'repeat_op_patients' => count($repeatPatients),
            'op_patients' => count($opPatients),
            'lead_revenue' => collect($channels)->sortByDesc('revenue')->values()->all()
        ];
    }
}
