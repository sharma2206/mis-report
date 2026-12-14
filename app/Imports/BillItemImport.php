<?php

namespace App\Imports;

use App\Enums\Branch;
use Carbon\Carbon;

class BillItemImport
{
    public const CREATION_DATE_COLUMN = 'bill_refund_creation_date_time';

    public function __construct(
        private Branch $branch,
        private ?string $date = null,
    ) {}

    public function mapRow(array $row, int $rowNumber): ?array
    {
        $uhid   = trim((string) $this->getValue($row, ['uhid'], ''));
        $billNo = trim((string) $this->getValue($row, ['bill_no', 'billno', 'bill_number'], ''));

        if (empty($uhid) && empty($billNo)) {
            return null;
        }

        $amount    = (float) $this->getValue($row, ['amount', 'amt', 'total_amount']);
        $discount = (float) $this->getValue($row, [
            'discount_amount',
            'discountamount',
            'discountamt',
            'discount_amt',
            'discount',
            'disc'
        ], 0);

        $netAmountRaw = $this->getValue($row, ['net_amount', 'net amount', 'netamount', 'net-amount'], null);
        if ($netAmountRaw !== null && trim((string) $netAmountRaw) !== '') {
            $netAmount = (float) $netAmountRaw;
        } elseif ($discount > 0) {
            $netAmount = $amount - $discount;
        } else {
            $netAmount = $amount;
        }

        // Derive discount_amount if not explicitly provided
        if ($discount <= 0 && $netAmount < $amount) {
            $discount = $amount - $netAmount;
        }

        $billCreationDateTime = $row[self::CREATION_DATE_COLUMN] ?? '';
        if (trim($billCreationDateTime) === '') {
            throw new \DomainException("CSV row {$rowNumber}: Bill / Refund Creation Date Time is missing.");
        }

        $billDate = self::reportDate($billCreationDateTime);
        if ($billDate === null) {
            throw new \DomainException("CSV row {$rowNumber}: Bill / Refund Creation Date Time is invalid.");
        }
        if ($this->date !== null && $billDate !== $this->date) {
            throw new \DomainException("CSV row {$rowNumber}: bill date {$billDate} differs from the selected date {$this->date}. Use the Bill Items card to preview a multi-day CSV.");
        }

        // Historical CSV callers can omit the column entirely.
        $hasQuantity = array_key_exists('quantity', $row) || array_key_exists('qty', $row);
        $token = trim((string) $this->getValue($row, ['quantity', 'qty'], $hasQuantity ? '' : '1'));
        if ($error = self::quantityError($token)) {
            throw new \DomainException("CSV row {$rowNumber}: {$error}");
        }
        $quantity = (int) $token;

        return [
            'branch'                   => $this->branch->value,
            'bill_date'                => $billDate,
            'bill_no'                  => $billNo ?: null,
            'uhid'                     => $uhid ?: null,
            'patient_id'               => $uhid ?: trim((string) $this->getValue($row, ['patient_id'], '')),
            'patient_name'             => trim((string) $this->getValue($row, ['patient_name'], '')) ?: null,
            'age'                      => trim((string) $this->getValue($row, ['age', 'patient_age'], '')) ?: null,
            'gender'                   => trim((string) $this->getValue($row, ['gender', 'patient_gender'], '')) ?: null,
            'ward'                     => trim((string) $this->getValue($row, ['ward'], '')) ?: null,
            'bed'                      => trim((string) $this->getValue($row, ['bed'], '')) ?: null,
            'visit_id'                 => trim((string) $this->getValue($row, ['visit_id', 'visit_id_admissionid', 'visitid', 'visit_idadmissionid'], '')) ?: null,
            'patient_type'             => $this->normalizePatientType($row['patient_type'] ?? null),
            'payer_type'               => strtolower(trim((string) $this->getValue($row, ['payer_type'], ''))) ?: null,
            'payer_name'               => trim((string) $this->getValue($row, ['payer_name', 'payer'], '')) ?: null,
            'payer_group'              => trim((string) $this->getValue($row, ['payer_group'], '')) ?: null,
            'insurance_company'        => trim((string) $this->getValue($row, ['insurance_company'], '')) ?: null,
            'corporate_name'           => trim((string) $this->getValue($row, ['corporate_name'], '')) ?: null,
            'service_type'             => trim($row['service_type'] ?? ''),
            'sub_department'           => trim($row['sub_department'] ?? '') ?: null,
            'service_item_code'        => trim((string) $this->getValue($row, ['service_item_code'], '')) ?: null,
            'service_item_name'        => trim((string) $this->getValue($row, ['service_item_name'], '')) ?: null,
            'treating_doctor'          => trim((string) $this->getValue($row, ['treating_doctor_team', 'treating_doctorteam', 'treating_doctor'], '')) ?: null,
            'treating_doctor_speciality' => trim((string) $this->getValue($row, ['treating_doctor_speciality'], '')) ?: null,
            'treating_department'      => trim((string) $this->getValue($row, ['treating_department', 'department'], '')) ?: null,
            'treating_sub_department'  => trim((string) $this->getValue($row, ['treating_sub_department'], '')) ?: null,
            'billing_category'         => trim((string) $this->getValue($row, ['billing_category'], '')) ?: null,
            'amount'                   => $amount,
            'discount_amount'          => round($discount, 2),
            'net_amount'               => $netAmount,
            'quantity'                 => $quantity,
            'payment_mode'             => trim((string) $this->getValue($row, ['settlement_payment_modes', 'payment_mode', 'payment_method'], '')) ?: null,
            'status'                   => $this->normalizeStatus($row['status'] ?? null),
        ];
    }

    public static function quantityError(string $token): ?string
    {
        return match (true) {
            ! preg_match('/^[+-]?[0-9]+(?:\.0+)?$/D', $token) => 'Quantity must be a non-blank whole number.',
            $token < -2147483648 || $token > 2147483647 => 'Quantity is outside the signed INT range.',
            default => null,
        };
    }

    private function getValue(array $row, array $keys, mixed $default = 0): mixed
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
                return $row[$key];
            }
        }

        return $default;
    }

    public static function reportDate(mixed $value): ?string
    {
        if (!$value || trim((string) $value) === '') {
            return null;
        }
        try {
            return Carbon::createFromFormat('d/m/Y, h:i a', trim((string) $value))->format('Y-m-d');
        } catch (\Exception) {
            try {
                return Carbon::parse($value)->format('Y-m-d');
            } catch (\Exception) {
                return null;
            }
        }
    }

    private function normalizeStatus(?string $status): string
    {
        $s = strtolower(trim($status ?? ''));
        return match (true) {
            in_array($s, ['refund', 'refunded'], true)                        => 'Refund',
            in_array($s, ['cancelled', 'canceled', 'cancel'], true)           => 'Cancelled',
            in_array($s, ['active', 'sale', 'billed', 'approved', ''], true)  => 'Sale',
            default                                                            => 'Sale',
        };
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
