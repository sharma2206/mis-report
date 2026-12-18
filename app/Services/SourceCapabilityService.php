<?php

namespace App\Services;

use App\Models\BillItem;
use App\Models\CashierCollection;
use App\Models\ErAdmission;
use App\Models\IpAdmission;
use App\Models\LabOrder;
use App\Models\PatientRegistration;
use App\Models\RadiologyOrder;
use App\Models\PackageConsumption;
use App\Models\SourceCapability;
use App\Models\Surgery;

class SourceCapabilityService
{
    private const CATALOG = [
        'registration' => ['label' => 'Patient Registration', 'capabilities' => ['registrations', 'patient_demographics', 'lead_sources']],
        'billing' => ['label' => 'Billing', 'capabilities' => ['revenue', 'op_visits', 'services', 'discounts']],
        'collections' => ['label' => 'Collections', 'capabilities' => ['collections', 'payment_modes', 'receipts']],
        'ip' => ['label' => 'IP Admissions', 'capabilities' => ['admissions', 'discharges', 'occupancy', 'los']],
        'er' => ['label' => 'Emergency', 'capabilities' => ['er_admissions']],
        'surgery' => ['label' => 'OT / Surgery', 'capabilities' => ['surgeries', 'ot_activity']],
        'packages' => ['label' => 'Packages', 'capabilities' => ['package_consumption']],
        'inventory' => ['label' => 'Inventory', 'capabilities' => []],
        'laboratory' => ['label' => 'Laboratory', 'capabilities' => ['lab_orders', 'lab_workflow', 'lab_turnaround']],
        'radiology' => ['label' => 'Radiology', 'capabilities' => ['radiology_orders', 'radiology_workflow', 'radiology_turnaround']],
        'insurance_claims' => ['label' => 'Insurance Claims', 'capabilities' => []],
        'bed_movement' => ['label' => 'Bed Movement', 'capabilities' => []],
    ];

    public function catalog(array $branches, bool $global): array
    {
        $stored = SourceCapability::query()->get()->keyBy('source_key');
        $detected = [
            'registration' => PatientRegistration::query()->whereIn('branch', $branches)->exists(),
            'billing' => BillItem::query()->whereIn('branch', $branches)->exists(),
            'collections' => CashierCollection::query()->whereIn('branch', $branches)->exists(),
            'ip' => IpAdmission::query()->whereIn('branch', $branches)->exists(),
            'er' => ErAdmission::query()->whereIn('branch', $branches)->exists(),
            'surgery' => Surgery::query()->whereIn('branch', $branches)->exists(),
            'packages' => PackageConsumption::query()->whereIn('branch', $branches)->exists(),
            'laboratory' => LabOrder::query()->whereIn('branch', $branches)->exists(),
            'radiology' => RadiologyOrder::query()->whereIn('branch', $branches)->exists(),
        ];

        $logs = \App\Models\ImportLog::query()->whereIn('branch', $branches)
            ->where('status', 'success')->whereNull('rolled_back_at');
        $types = ['billing' => 'bill', 'collections' => 'cashier', 'packages' => 'package', 'laboratory' => 'lab'];

        return collect(self::CATALOG)->map(function (array $definition, string $key) use ($stored, $detected, $logs, $types, $global) {
            $record = $global ? $stored->get($key) : null;
            $aliases = CsvProcessingService::SOURCE_TYPES[$types[$key] ?? $key] ?? [];
            $sync = $aliases ? (clone $logs)->whereIn('report_type', $aliases)->max('created_at') : null;
            $status = $record?->status
                ?? (($detected[$key] ?? false) ? 'connected' : 'not_connected');

            return [
                'key' => $key,
                'label' => $definition['label'],
                'status' => $status,
                'adapter' => $record?->adapter,
                'last_synced_at' => $sync ? \Carbon\CarbonImmutable::parse($sync)->toISOString() : $record?->last_synced_at?->toISOString(),
                'capabilities' => $record?->capabilities ?? $definition['capabilities'],
                'metadata' => [],
            ];
        })->values()->all();
    }
}
