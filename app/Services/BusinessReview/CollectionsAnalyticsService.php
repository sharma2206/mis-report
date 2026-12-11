<?php

namespace App\Services\BusinessReview;

final class CollectionsAnalyticsService
{
    public static function calculate(array $v, ?float $collectionTarget): array
    {
        $ar = ['opening_outstanding', 'credit_sales', 'credit_collections', 'tds', 'credit_notes', 'write_offs', 'ar_adjustments', 'closing_outstanding'];
        // Allocation feed supplies cash applied excluding TDS. Other adjustments are signed.
        $bridge = in_array(null, array_intersect_key($v, array_flip($ar)), true) ? null :
            round($v['opening_outstanding'] + $v['credit_sales'] - $v['credit_collections'] - $v['tds']
                - $v['credit_notes'] - $v['write_offs'] + $v['ar_adjustments'] - $v['closing_outstanding'], 4);

        return [
            'collection_achievement' => ReviewMetrics::ratio($v['credit_collections'] !== null && $v['tds'] !== null ? $v['credit_collections'] + $v['tds'] : null, $collectionTarget, 100),
            'ar_bridge_variance' => $bridge,
        ];
    }
}
