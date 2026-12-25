<?php

namespace App\Services;

use App\Models\LabOrder;
use App\Models\RadiologyOrder;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;

class DiagnosticAnalyticsService
{
    public function overview(string $type, array $branches, string $from, string $to, array $filters): array
    {
        abort_unless(TenantContext::id(), 403);
        abort_if($from > $to, 422, 'The end date must be on or after the start date.');
        $query = $this->orders($type, $branches, $filters)->whereBetween('order_date', [$from, $to]);

        $groupColumns = [
            'status',
            'stage',
            'sub_department',
            'patient_type',
            'gender',
            'payer_group',
            'ordering_department',
            'doctor',
            'booking_source',
            $type === 'lab' ? 'sample_type' : 'machine_name',
            $type === 'lab' ? 'collection_mode' : 'room_name'
        ];
        $phases = $type === 'lab' ? [
            ['Booking to collection', 'booked_at', 'collected_at'],
            ['Collection to acknowledgement', 'collected_at', 'acknowledged_at'],
            ['Acknowledgement to processing', 'acknowledged_at', 'processed_at'],
            ['Processing to result entry', 'processed_at', 'result_at'],
            ['Result entry to verification', 'result_at', 'verified_at'],
            ['Verification to upload', 'verified_at', 'uploaded_at'],
        ] : [
            ['Creation to acknowledgement', 'booked_at', 'acknowledged_at'],
            ['Acknowledgement to check-in', 'acknowledged_at', 'checkin_at'],
            ['Check-in to scan start', 'checkin_at', 'scan_in_at'],
            ['Scan duration', 'scan_in_at', 'scan_out_at'],
            ['Scan end to result entry', 'scan_out_at', 'result_at'],
            ['Result entry to verification', 'result_at', 'verified_at'],
        ];

        $columns = array_unique([
            'id',
            'branch',
            'uhid',
            'order_date',
            'service_name',
            'outsource',
            'tat_minutes',
            'processing_minutes',
            ...$groupColumns,
            ...array_column($phases, 1),
            ...array_column($phases, 2)
        ]);
        $kpis = array_fill_keys([
            'total',
            'patients',
            'completed',
            'in_progress',
            'pending',
            'cancelled',
            'outsourced',
            'tat_count',
            'processing_count'
        ], 0);
        $groups = array_fill_keys($groupColumns, []);
        $timings = array_map(fn($phase) => ['label' => $phase[0], 'count' => 0, 'minutes' => 0], $phases);
        $patients = $services = $trend = [];
        $tatTotal = $processingTotal = 0;

        foreach ($query->select($columns)->toBase()->lazyById(5000) as $row) {
            $kpis['total']++;
            if ($row->uhid !== null) {
                $patients[mb_strtolower($row->branch) . '|' . mb_strtolower($row->uhid)] = true;
            }
            $status = strtolower((string) $row->status);
            $completed = (int) ($status === 'completed');
            $kpis['completed'] += $completed;
            $kpis['in_progress'] += (int) ($status === 'in progress');
            $kpis['pending'] += (int) ($status === 'pending');
            $kpis['cancelled'] += (int) ($status === 'cancelled');
            $kpis['outsourced'] += (int) (strtolower((string) $row->outsource) === 'yes');

            $serviceKey = mb_strtolower((string) $row->service_name);
            $services[$serviceKey] ??= ['label' => $row->service_name, 'count' => 0, 'completed' => 0, 'tat_count' => 0, 'tat_total' => 0];
            $services[$serviceKey]['count']++;
            $services[$serviceKey]['completed'] += $completed;
            if ($row->tat_minutes !== null) {
                $kpis['tat_count']++;
                $tatTotal += (int) $row->tat_minutes;
                $services[$serviceKey]['tat_count']++;
                $services[$serviceKey]['tat_total'] += (int) $row->tat_minutes;
            }
            if ($row->processing_minutes !== null) {
                $kpis['processing_count']++;
                $processingTotal += (int) $row->processing_minutes;
            }

            $date = $row->order_date;
            $trend[$date] ??= ['date' => $date, 'count' => 0, 'completed' => 0];
            $trend[$date]['count']++;
            $trend[$date]['completed'] += $completed;

            foreach ($groupColumns as $column) {
                $label = $row->$column === null || $row->$column === '' ? 'Unknown' : $row->$column;
                $key = mb_strtolower($label);
                $groups[$column][$key] ??= ['label' => $label, 'count' => 0];
                $groups[$column][$key]['count']++;
            }
            foreach ($phases as $index => [, $start, $end]) {
                if ($row->$start === null || $row->$end === null || $row->$end < $row->$start) {
                    continue;
                }
                $timings[$index]['count']++;
                $timings[$index]['minutes'] += intdiv(strtotime($row->$end . ' UTC') - strtotime($row->$start . ' UTC'), 60);
            }
        }

        $kpis['patients'] = count($patients);
        $kpis['avg_tat'] = $this->average($tatTotal, $kpis['tat_count']);
        $kpis['avg_processing'] = $this->average($processingTotal, $kpis['processing_count']);
        foreach ($groups as &$group) {
            $group = collect($group)->sortBy([['count', 'desc'], ['label', 'asc']])->values()->all();
        }
        unset($group);
        foreach ($services as &$service) {
            $service['avg_tat'] = $this->average($service['tat_total'], $service['tat_count']);
            unset($service['tat_total']);
        }
        unset($service);
        foreach ($timings as &$timing) {
            $timing['average'] = $this->average($timing['minutes'], $timing['count']);
            unset($timing['minutes']);
        }
        unset($timing);
        ksort($trend);

        return [
            'kpis' => $kpis,
            'groups' => $groups,
            'services' => collect($services)->sortBy([['count', 'desc'], ['label', 'asc']])->values()->all(),
            'trend' => array_values($trend),
            'timings' => $timings
        ];
    }

    public function orders(string $type, array $branches, array $filters): Builder
    {
        abort_unless(TenantContext::id(), 403);
        $model = match ($type) {
            'lab' => LabOrder::class,
            'radiology' => RadiologyOrder::class,
            default => abort(404),
        };
        $query = $model::query()->whereIn('branch', $branches)
            ->latestReportVersion();

        foreach (
            [
                'departments' => 'department',
                'patient_types' => 'patient_type',
                'genders' => 'gender',
                'doctors' => 'doctor',
                'payers' => 'payer_name',
                'service_categories' => 'sub_department'
            ] as $filter => $column
        ) {
            if (!empty($filters[$filter])) {
                $query->whereIn($column, $filters[$filter]);
            }
        }

        return $query;
    }

    private function average(int $total, int $count): ?float
    {
        return $count > 0 ? round($total / $count, 1) : null;
    }
}
