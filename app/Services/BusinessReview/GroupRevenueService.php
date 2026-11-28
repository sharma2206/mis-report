<?php

namespace App\Services\BusinessReview;

final class GroupRevenueService
{
    public static function compare(?float $net, ?float $previous, ?float $target, ?float $prorata, ?float $denominator): array
    {
        return [
            'growth' => ReviewMetrics::ratio($net !== null && $previous !== null ? $net - $previous : null, $previous, 100),
            'contribution' => ReviewMetrics::ratio($net, $denominator, 100), 'previous_net_revenue' => $previous,
            'revenue_target' => $target, 'prorata_target' => $prorata,
            'achievement' => ReviewMetrics::ratio($net, $prorata, 100),
            'variance' => $net !== null && $prorata !== null ? round($net - $prorata, 4) : null,
        ];
    }
}
