<?php

namespace Tests\Unit;

use App\Services\BusinessReview\ReviewMetrics;
use PHPUnit\Framework\TestCase;

class BusinessReviewMetricsTest extends TestCase
{
    public function test_weighted_bed_and_mri_metrics_keep_denominators(): void
    {
        $v = ReviewMetrics::derived(['stay_days' => 9, 'discharges' => 3, 'occupied_bed_days' => 15, 'available_bed_days' => 20,
            'arpob_revenue' => 30000, 'op_mri_units' => 4, 'ip_mri_units' => 2, 'mri_revenue' => 12000, 'mri_arpp_count' => 6, 'mri_operating_days' => 2], 5, null, null, null, null, null);
        foreach (['alos' => 3, 'average_census' => 3, 'occupancy' => 75, 'arpob' => 2000, 'mri_daily_average' => 3, 'mri_arpp' => 2000] as $k => $expected) {
            $this->assertEquals($expected, $v[$k]);
        }
    }

    public function test_financial_comparisons_and_ar_bridge(): void
    {
        $v = ReviewMetrics::derived(['net_revenue' => 90, 'opening_outstanding' => 100, 'credit_sales' => 70, 'credit_collections' => 40,
            'tds' => 3, 'credit_notes' => 5, 'write_offs' => 2, 'ar_adjustments' => -1, 'closing_outstanding' => 119], 30, 100, 150, 100, 80, 180);
        foreach (['growth' => -10, 'achievement' => 90, 'variance' => -10, 'contribution' => 50, 'collection_achievement' => 53.75, 'ar_bridge_variance' => 0] as $k => $expected) {
            $this->assertEquals($expected, $v[$k]);
        }
    }

    public function test_unavailable_inputs_and_zero(): void
    {
        $v = ReviewMetrics::derived(['net_revenue' => 0, 'occupied_bed_days' => 0], 1, 0, null, null, null, null);
        $this->assertNull($v['growth']);
        $this->assertNull($v['arpob']);
        $this->assertNull($v['ar_bridge_variance']);
        $this->assertSame(0.0, $v['average_census']);
        $this->assertNull($v['mri_arpp']);
    }
}
