<?php

namespace App\Services;

use App\Enums\Branch;
use App\Models\KpiDefinition;
use InvalidArgumentException;

/**
 * Resolves a stored KPI definition by calling the existing DashboardKpiService.
 * Formulas stay in that service. This class only chooses which method to run.
 */
class KpiEngine
{
    public function __construct(private DashboardKpiService $kpis) {}

    public function methodology(KpiDefinition $definition): array
    {
        $calculator = $definition->calculator;
        $census = 'Count admissions through period end still open after that day';
        [$numerator, $exclude] = match ($calculator) {
            'revenue' => ['Sum signed net_amount', 'Statuses outside Sale, Active and Refund'],
            'pharmacy_revenue' => ['Sum signed Pharmacy net_amount', 'Other services and statuses outside Sale, Active and Refund'],
            'cash_collection' => ['Sum paid_amount by collection date', 'No additional exclusions'],
            'package_revenue' => ['Sum amount by consumption date', 'No additional exclusions'],
            'op_count' => ['Count distinct OP visit IDs using UHID for missing or empty IDs', 'Null UHID and statuses outside Sale and Active'],
            'ip_count', 'admissions' => ['Count IP admission records by admission date', 'No additional exclusions'],
            'er_count' => ['Count ER records by admission date', 'No additional exclusions'],
            'discharges' => ['Count IP records by discharge date', 'Open admissions'],
            'beds_occupied', 'occupancy' => [$census, 'Discharged on or before period end'],
            default => [null, null],
        };
        $occupancy = $calculator === 'occupancy';
        $clinical = ['departments', 'doctors', 'genders', 'age_groups', 'specialties', 'wards', 'payers'];
        $filters = match ($definition->source) {
            'bill' => [...$clinical, 'patient_types', 'payment_types', 'insurance', 'corporate', 'service_categories'],
            'cashier' => ['departments', 'patient_types', 'payment_types', 'payers'],
            'package' => ['departments'],
            'ip', 'er' => $occupancy ? [] : $clinical,
            default => [],
        };

        return [
            'formula' => $occupancy ? '100 * occupied beds / configured branch beds' : $numerator,
            'numerator' => $numerator,
            'denominator' => $occupancy ? 'Positive branch bed count' : null,
            'exclusions' => $exclude,
            'applicable_filters' => ['branch', 'from', 'to', ...$filters],
            'period' => in_array($calculator, ['beds_occupied', 'occupancy'], true) ? 'End of final day' : 'Inclusive date range',
            'definition_updated_at' => $definition->updated_at?->toISOString(),
        ];
    }

    public function evaluate(KpiDefinition $definition, Branch|string $branch, string $from, ?string $to = null, array $filters = []): int|float|null
    {
        $to ??= $from;

        return match ($definition->calculator) {
            'revenue'          => $this->kpis->calculateRevenue($branch, $from, $to, $filters),
            'pharmacy_revenue' => $this->kpis->calculatePharmacyRevenue($branch, $from, $to, $filters),
            'cash_collection'  => $this->kpis->calculateCashCollection($branch, $from, $to, $filters),
            'package_revenue'  => $this->kpis->calculatePackageRevenue($branch, $from, $to, $filters),
            'op_count'         => $this->kpis->calculateOpCount($branch, $from, $to, $filters),
            'ip_count'         => $this->kpis->calculateIpCount($branch, $from, $to, null, $filters),
            'admissions'       => $this->kpis->calculateIpCount($branch, $from, $to, null, $filters),
            'discharges'       => $this->kpis->calculateDischarges($branch, $from, $to, null, $filters),
            'er_count'         => $this->kpis->calculateErCount($branch, $from, $to, null, $filters),
            'beds_occupied'    => $this->kpis->calculateBedsOccupied($branch, $to, null, $filters),
            'occupancy'        => !empty($filters['departments']) ? null : $this->kpis->calculateOccupancy($branch, $to),
            default            => throw new InvalidArgumentException("Unknown KPI calculator [{$definition->calculator}]."),
        };
    }
}
