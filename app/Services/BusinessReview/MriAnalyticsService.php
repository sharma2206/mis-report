<?php

namespace App\Services\BusinessReview;

final class MriAnalyticsService
{
    public static function calculate(array $v): array
    {
        $units = $v['op_mri_units'] !== null && $v['ip_mri_units'] !== null ? $v['op_mri_units'] + $v['ip_mri_units'] : null;

        return [
            'mri_daily_average' => ReviewMetrics::ratio($units, $v['mri_operating_days']),
            'mri_arpp' => ReviewMetrics::ratio($v['mri_revenue'], $v['mri_arpp_count']),
        ];
    }
}
