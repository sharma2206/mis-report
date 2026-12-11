<?php

namespace App\Services\BusinessReview;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TargetAchievementService
{
    public const METRICS = ['net_revenue', 'ip_revenue', 'op_revenue', 'er_revenue', 'ip_volume', 'op_volume', 'er_volume', 'credit_collections', 'mri_revenue', 'op_mri_units', 'ip_mri_units'];

    public function history(array $f)
    {
        return DB::table('brm_targets')->where('tenant_id', $f['tenant'])->whereIn('branch_id', array_keys($f['branches']))
            ->whereBetween('month', [substr($f['from'], 0, 7).'-01', $f['to']])
            ->when($f['dept_restricted'], fn ($q) => $q->whereIn('department', $f['departments']))
            ->when($f['speciality'] ?? null, fn ($q, $v) => $q->where('speciality', $v))
            ->orderByDesc('version');
    }

    public function totals(array $f, string $metric, Collection $approved): array
    {
        if (! $f['branches'] || ! empty($f['entity']) || ! empty($f['patient_category']) || ! empty($f['revenue_category'])) {
            return [null, null];
        }
        $targets = $approved->where('metric', $metric)->where('speciality', $f['speciality'] ?? '')
            ->whereIn('branch_id', array_keys($f['branches']))
            ->whereIn('department', $f['dept_restricted'] ? $f['departments'] : [''])
            ->whereBetween('month', [substr($f['from'], 0, 7).'-01', $f['to']])
            ->unique(fn ($r) => json_encode([$r->month, $r->branch_id, $r->department]));
        $start = CarbonImmutable::parse($f['from']);
        $end = CarbonImmutable::parse($f['to']);
        $months = (int) $start->startOfMonth()->diffInMonths($end->startOfMonth()) + 1;
        $expected = $months * count($f['branches']) * ($f['dept_restricted'] ? count($f['departments']) : 1);
        if (! $expected || $targets->count() !== $expected) {
            return [null, null];
        }
        $partial = 0;
        foreach ($targets as $row) {
            $month = CarbonImmutable::parse($row->month);
            $days = $month->max($start)->diffInDays($month->endOfMonth()->startOfDay()->min($end)) + 1;
            if ($days < $month->daysInMonth && $row->proration !== 'calendar_days') {
                return [(float) $targets->sum('value'), null];
            }
            $partial += $row->value * $days / $month->daysInMonth;
        }

        return [(float) $targets->sum('value'), round($partial, 2)];
    }
}
