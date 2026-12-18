<?php

namespace App\Services;

use App\Support\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class DiagnosticAnalyticsService
{
    public function overview(string $type, array $branches, string $from, string $to, array $filters): array
    {
        $table = $type === 'lab' ? 'lab_orders' : 'radiology_orders';
        $latest = DB::table($table)->where('tenant_id', TenantContext::id())
            ->whereIn('branch', $branches)->whereBetween('order_date', [$from, $to])
            ->whereNull('deleted_at')->groupBy('branch', 'identity')->selectRaw('MAX(id) as id');
        $query = DB::table($table)->whereIn('id', $latest);
        foreach (['departments' => 'department', 'patient_types' => 'patient_type', 'genders' => 'gender',
            'doctors' => 'doctor', 'payers' => 'payer_name', 'service_categories' => 'sub_department'] as $filter => $column) {
            if (!empty($filters[$filter])) {
                $query->whereIn($column, $filters[$filter]);
            }
        }

        $summary = (clone $query)->selectRaw("
            COUNT(*) AS total,
            COUNT(DISTINCT branch, uhid) AS patients,
            SUM(CASE WHEN LOWER(status) = 'completed' THEN 1 ELSE 0 END) AS completed,
            SUM(CASE WHEN LOWER(status) = 'in progress' THEN 1 ELSE 0 END) AS in_progress,
            SUM(CASE WHEN LOWER(status) = 'pending' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN LOWER(status) = 'cancelled' THEN 1 ELSE 0 END) AS cancelled,
            SUM(CASE WHEN LOWER(outsource) = 'yes' THEN 1 ELSE 0 END) AS outsourced,
            COUNT(tat_minutes) AS tat_count,
            AVG(tat_minutes) AS avg_tat,
            COUNT(processing_minutes) AS processing_count,
            AVG(processing_minutes) AS avg_processing
        ")->first();
        $kpis = [];
        foreach ((array) $summary as $key => $value) {
            $kpis[$key] = str_starts_with($key, 'avg_') ? ($value === null ? null : round((float) $value, 1)) : (int) $value;
        }

        $groups = [];
        foreach (['status', 'stage', 'sub_department', 'patient_type', 'gender', 'payer_group',
            'ordering_department', 'doctor', 'booking_source', $type === 'lab' ? 'sample_type' : 'machine_name',
            $type === 'lab' ? 'collection_mode' : 'room_name'] as $column) {
            $groups[$column] = $this->distribution($query, $column);
        }

        $services = (clone $query)->selectRaw("service_name AS label, COUNT(*) AS count,
            SUM(CASE WHEN LOWER(status) = 'completed' THEN 1 ELSE 0 END) AS completed,
            COUNT(tat_minutes) AS tat_count, AVG(tat_minutes) AS avg_tat")
            ->groupBy('service_name')->orderByDesc('count')->orderBy('service_name')->get()
            ->map(fn ($row) => [
                'label' => $row->label, 'count' => (int) $row->count, 'completed' => (int) $row->completed,
                'tat_count' => (int) $row->tat_count, 'avg_tat' => $row->avg_tat === null ? null : round((float) $row->avg_tat, 1),
            ]);

        $trend = (clone $query)->selectRaw("order_date AS date, COUNT(*) AS count,
            SUM(CASE WHEN LOWER(status) = 'completed' THEN 1 ELSE 0 END) AS completed")
            ->groupBy('order_date')->orderBy('order_date')->get();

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
        $timings = [];
        foreach ($phases as [$label, $start, $end]) {
            $measurement = (clone $query)->whereColumn($end, '>=', $start)
                ->selectRaw("COUNT(*) AS count, AVG(TIMESTAMPDIFF(MINUTE, $start, $end)) AS average")
                ->first();
            $timings[] = ['label' => $label, 'count' => (int) $measurement->count,
                'average' => $measurement->average === null ? null : round((float) $measurement->average, 1)];
        }

        return ['kpis' => $kpis, 'groups' => $groups, 'services' => $services, 'trend' => $trend, 'timings' => $timings];
    }

    private function distribution(Builder $query, string $column): array
    {
        return (clone $query)->selectRaw("COALESCE(NULLIF($column, ''), 'Unknown') AS label, COUNT(*) AS count")
            ->groupBy('label')->orderByDesc('count')->orderBy('label')->get()
            ->map(fn ($row) => ['label' => $row->label, 'count' => (int) $row->count])->all();
    }
}
