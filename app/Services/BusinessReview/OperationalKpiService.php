<?php

namespace App\Services\BusinessReview;

final class OperationalKpiService
{
    public static function calculate(array $v, int $days): array
    {
        return [
            'alos' => ReviewMetrics::ratio($v['stay_days'], $v['discharges']),
            'average_census' => ReviewMetrics::ratio($v['occupied_bed_days'], $days),
            'occupancy' => ReviewMetrics::ratio($v['occupied_bed_days'], $v['available_bed_days'], 100),
            'arpob' => ReviewMetrics::ratio($v['arpob_revenue'], $v['occupied_bed_days']),
        ];
    }
}
