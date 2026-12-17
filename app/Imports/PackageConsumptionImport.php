<?php

namespace App\Imports;

use App\Enums\Branch;
use Carbon\Carbon;

class PackageConsumptionImport
{
    public const DATE_COLUMNS = ['bill_date_time', 'consumption_date_time', 'order_date_time'];

    public function __construct(
        private Branch $branch,
        private string $date
    ) {}

    public function mapRow(array $row): ?array
    {
        $serviceType = strtolower(trim($row['package_service_type'] ?? ''));
        if ($serviceType !== 'pharmacy') {
            return null;
        }

        $rawAmount = str_replace(',', '', $row['service_item_amount'] ?? '0');
        $amount    = (float) trim($rawAmount);

        // Prefer the bill/consumption date from the CSV; fall back to the upload date.
        $consumptionDate = self::reportDate($row) ?? $this->date;
        if ($consumptionDate !== $this->date) {
            $billNo = trim($row['bill_no'] ?? '') ?: 'Unknown bill';
            throw new \DomainException(
                "Package consumption date {$consumptionDate} for {$billNo} does not match selected import date {$this->date}."
            );
        }

        return [
            'branch'               => $this->branch->value,
            'consumption_date'     => $consumptionDate,
            'uhid'                 => trim($row['uhid'] ?? '') ?: null,
            'patient_name'         => trim($row['patient_name'] ?? '') ?: null,
            'bill_no'              => trim($row['bill_no'] ?? '') ?: null,
            'patient_type'         => $this->normalizePatientType($row['patient_type'] ?? null),
            'payer_type'           => strtolower(trim($row['payer_type'] ?? '')) ?: null,
            'payer_name'           => trim($row['payer_name'] ?? '') ?: null,
            'package_type'         => trim($row['package_type'] ?? '') ?: null,
            'package_sub_type'     => trim($row['package_sub_type'] ?? '') ?: null,
            'package_name'         => trim($row['package_name'] ?? '') ?: null,
            'package_codes'        => trim($row['package_codes'] ?? '') ?: null,
            'department'           => trim($row['department'] ?? '') ?: null,
            'sub_department'       => trim($row['sub_department'] ?? '') ?: null,
            'billing_category'     => trim($row['billing_category'] ?? '') ?: null,
            'package_service_type' => trim($row['package_service_type'] ?? '') ?: null,
            'package_service_item' => trim($row['package_service_item'] ?? '') ?: null,
            'amount'               => round($amount, 2),
            'service_item_amount'  => round($amount, 2),
            'order_by'             => trim($row['order_by'] ?? '') ?: null,
        ];
    }

    public static function reportDate(array $row): ?string
    {
        foreach (self::DATE_COLUMNS as $column) {
            $value = trim((string) ($row[$column] ?? ''));
            if ($value === '') {
                continue;
            }
            try {
                return Carbon::createFromFormat('d/m/Y, h:i a', $value)->format('Y-m-d');
            } catch (\Exception) {
                try {
                    return Carbon::parse($value)->format('Y-m-d');
                } catch (\Exception) {
                    continue;
                }
            }
        }

        return null;
    }

    private function normalizePatientType(?string $type): ?string
    {
        if (!$type || trim($type) === '') {
            return null;
        }

        $t = strtoupper(trim($type));

        return match (true) {
            str_contains($t, 'OP')                                   => 'OP',
            str_contains($t, 'IP'), str_contains($t, 'INPATIENT')    => 'IP',
            str_contains($t, 'ER'), str_contains($t, 'EMERGENCY')    => 'ER',
            default                                                   => $t,
        };
    }
}
