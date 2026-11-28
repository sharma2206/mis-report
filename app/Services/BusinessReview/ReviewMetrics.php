<?php

namespace App\Services\BusinessReview;

final class ReviewMetrics
{
    // Each input is supplied by a verified reporting batch at its declared grain.
    public const INPUTS = [
        'gross_revenue', 'net_revenue', 'ip_revenue', 'op_revenue', 'er_revenue',
        'ip_volume', 'op_volume', 'er_volume', 'discharges', 'elective', 'emergency', 'surgeries',
        'stay_days', 'occupied_bed_days', 'available_bed_days', 'arpob_revenue',
        'op_mri_units', 'ip_mri_units', 'mri_revenue', 'mri_arpp_count', 'mri_operating_days', 'billed_mri_units',
        'collections', 'opening_outstanding', 'closing_outstanding', 'credit_sales', 'cash_sales',
        'tpa_sales', 'corporate_sales', 'credit_collections', 'cash_collections', 'tds', 'credit_notes',
        'write_offs', 'ar_adjustments', 'ip_pharmacy_revenue',
    ];

    public const SECTIONS = [
        'overview' => ['gross_revenue', 'net_revenue', 'revenue_target', 'achievement', 'growth', 'ip_revenue', 'op_revenue', 'er_revenue', 'ip_volume', 'op_volume', 'collections', 'closing_outstanding'],
        'revenue' => ['gross_revenue', 'net_revenue', 'op_revenue', 'ip_revenue', 'er_revenue', 'ip_pharmacy_revenue', 'growth', 'revenue_target', 'achievement', 'variance'],
        'branches' => ['net_revenue', 'growth', 'contribution', 'op_revenue', 'ip_revenue', 'er_revenue', 'achievement'],
        'specialities' => ['net_revenue', 'ip_volume', 'op_volume', 'growth', 'contribution'],
        'targets' => ['net_revenue', 'revenue_target', 'prorata_target', 'achievement', 'variance'],
        'ip' => ['ip_volume', 'discharges', 'elective', 'emergency', 'ip_revenue'],
        'op' => ['op_volume', 'op_revenue'], 'er' => ['er_volume', 'er_revenue'],
        'operational-kpis' => ['alos', 'average_census', 'occupancy', 'arpob', 'surgeries'],
        'mri' => ['op_mri_units', 'ip_mri_units', 'mri_revenue', 'mri_daily_average', 'mri_arpp', 'billed_mri_units'],
        'collections' => ['opening_outstanding', 'credit_sales', 'cash_sales', 'tpa_sales', 'corporate_sales', 'credit_collections', 'cash_collections', 'tds', 'collections', 'credit_notes', 'write_offs', 'ar_adjustments', 'closing_outstanding', 'ar_bridge_variance', 'collection_achievement'],
    ];

    public static function ratio(?float $a, ?float $b, float $scale = 1): ?float
    {
        return $a === null || $b === null || $b == 0 ? null : round($scale * $a / $b, 4);
    }

    public static function definition(string $metric): string
    {
        return match ($metric) {
            'alos' => 'Discharged stay-days / eligible IP discharges',
            'average_census' => 'Occupied bed-days / covered calendar days',
            'occupancy' => '100 × occupied bed-days / available staffed bed-days',
            'arpob' => 'Eligible IP revenue / occupied bed-days',
            'mri_daily_average' => 'Completed OP and IP MRI units / operating days',
            'mri_arpp' => 'MRI revenue / owner-approved MRI denominator',
            'growth' => '100 × change in net revenue / comparison-period net revenue',
            'contribution' => '100 × category net revenue / visible net revenue',
            'variance' => 'Net revenue less applicable approved prorata target',
            'achievement' => '100 × net revenue / applicable approved prorata target',
            'collection_achievement' => '100 × (applied credit cash + TDS) / applicable approved collection target',
            'ar_bridge_variance' => 'Opening AR + credit postings − applied cash − TDS − credit notes − write-offs + signed adjustments − ledger closing AR',
            'opening_outstanding' => 'Opening ledger balance on the first reporting day',
            'closing_outstanding' => 'Closing ledger balance on the last reporting day',
            'revenue_target' => 'Sum of latest approved monthly net revenue targets in scope',
            'prorata_target' => 'Approved target weighted by its configured period rule',
            default => 'Sum of verified '.str_replace('_', ' ', $metric).' entries across the selected dates and authorized scope',
        };
    }

    public static function derived(array $v, int $days, ?float $previous, ?float $target, ?float $prorata, ?float $collectionTarget, ?float $denominator): array
    {
        $v += array_fill_keys(self::INPUTS, null);

        return $v + OperationalKpiService::calculate($v, $days)
            + MriAnalyticsService::calculate($v)
            + GroupRevenueService::compare($v['net_revenue'], $previous, $target, $prorata, $denominator)
            + CollectionsAnalyticsService::calculate($v, $collectionTarget);
    }
}
