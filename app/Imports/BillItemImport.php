<?php

namespace App\Imports;

use App\Enums\Branch;
use App\Models\BillItem;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\RemembersChunkOffset;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class BillItemImport extends DefaultValueBinder implements ToCollection, WithHeadingRow, WithChunkReading, WithCustomValueBinder
{
    use RemembersChunkOffset;

    public const CREATION_DATE_COLUMN = 'bill_refund_creation_date_time';

    private array $quantityColumns = [];

    public int $sourceRowOffset = 0;

    public function bindValue(Cell $cell, mixed $value): bool
    {
        // Keep quantity text intact while the default binder handles other fields.
        $column = $cell->getColumn();
        if ($cell->getRow() === 1 && in_array(strtolower(trim((string) $value)), ['quantity', 'qty'], true)) {
            $this->quantityColumns[$column] = true;
        }
        if ($cell->getRow() > 1 && isset($this->quantityColumns[$column])) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public int $rowCount = 0;

    public function __construct(
        private Branch $branch,
        private string $date,
    ) {}

    public function collection(Collection $rows): void
    {
        $insert = [];

        $sourceRow = ($this->getChunkOffset() ?? 2) + $this->sourceRowOffset;
        foreach ($rows as $row) {
            $rowNumber = $sourceRow++;
            $uhid   = trim($this->getValue($row, ['uhid'], ''));
            $billNo = trim($this->getValue($row, ['bill_no', 'billno', 'bill_number'], ''));

            if (empty($uhid) && empty($billNo)) {
                continue;
            }

            $amount    = (float) $this->getValue($row, ['amount', 'amt', 'total_amount']);
            $discount = (float) $this->getValue($row, [
                'discount_amount',
                'discount amount',
                'discount amt',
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

            /*
             * ---------------------------------------------------------
             * BILL DATE
             *
             * CSV Header:
             * Bill / Refund Creation Date Time
             *
             * DO NOT use $this->date here.
             * ---------------------------------------------------------
             */
            $billCreationDateTime = $this->getValue(
                $row,
                [
                    self::CREATION_DATE_COLUMN,
                    'bill / refund creation date time',
                    'bill/refund creation date time',
                    'bill refund creation date time',
                ],
                null
            );

            if (
                $billCreationDateTime === null ||
                trim((string) $billCreationDateTime) === ''
            ) {

                throw new \DomainException("CSV row {$rowNumber}: Bill / Refund Creation Date Time is missing.");
            }

            $billDate = self::reportDate($billCreationDateTime);
            if ($billDate === null) {
                throw new \DomainException("CSV row {$rowNumber}: Bill / Refund Creation Date Time is invalid.");
            }
            if ($billDate !== $this->date) {
                throw new \DomainException("CSV row {$rowNumber}: bill date {$billDate} differs from the selected date {$this->date}. Use the Bill Items card to preview a multi-day CSV.");
            }

            /*
             * ---------------------------------------------------------
             * OTHER FIELDS
             * ---------------------------------------------------------
             */
            $patientType = $this->getValue(
                $row,
                [
                    'patient_type',
                    'patient type',
                ],
                null
            );

            $serviceType = $this->getValue(
                $row,
                [
                    'service_type',
                    'service type',
                ],
                ''
            );

            $subDepartment = $this->getValue(
                $row,
                [
                    'sub_department',
                    'sub-department',
                    'sub department',
                ],
                null
            );

            $status = $this->getValue(
                $row,
                [
                    'status',
                ],
                'Active'
            );

            // Historical CSV callers can omit the column entirely.
            $hasQuantity = $row->has('quantity') || $row->has('qty');
            $token = trim((string) $this->getValue($row, ['quantity', 'qty'], $hasQuantity ? '' : '1'));
            if ($error = self::quantityError($token)) {
                throw new \DomainException("CSV row {$rowNumber}: {$error}");
            }
            $quantity = (int) $token;

            /*
             * ---------------------------------------------------------
             * INSERT
             * ---------------------------------------------------------
             */
            $insert[] = [
                'branch'                   => $this->branch->value,
                'bill_date'                => $billDate,
                'bill_no'                  => $billNo ?: null,
                'uhid'                     => $uhid ?: null,
                'patient_id'               => $uhid ?: trim($this->getValue($row, ['patient_id'], '')),
                'patient_name'             => trim($this->getValue($row, ['patient_name'], '')) ?: null,
                'age'                      => trim($this->getValue($row, ['age', 'patient_age'], '')) ?: null,
                'gender'                   => trim($this->getValue($row, ['gender', 'patient_gender'], '')) ?: null,
                'ward'                     => trim($this->getValue($row, ['ward'], '')) ?: null,
                'bed'                      => trim($this->getValue($row, ['bed'], '')) ?: null,
                'visit_id'                 => trim($this->getValue($row, ['visit_id', 'visit_id_admissionid', 'visitid', 'visit_idadmissionid'], '')) ?: null,
                'patient_type'             => $this->normalizePatientType($row['patient_type'] ?? null),
                'payer_type'               => strtolower(trim($this->getValue($row, ['payer_type'], ''))) ?: null,
                'payer_name'               => trim($this->getValue($row, ['payer_name', 'payer'], '')) ?: null,
                'payer_group'              => trim($this->getValue($row, ['payer_group'], '')) ?: null,
                'insurance_company'        => trim($this->getValue($row, ['insurance_company'], '')) ?: null,
                'corporate_name'           => trim($this->getValue($row, ['corporate_name'], '')) ?: null,
                'service_type'             => trim($row['service_type'] ?? ''),
                'sub_department'           => trim($row['sub_department'] ?? '') ?: null,
                'service_item_code'        => trim($this->getValue($row, ['service_item_code'], '')) ?: null,
                'service_item_name'        => trim($this->getValue($row, ['service_item_name'], '')) ?: null,
                'treating_doctor'          => trim($this->getValue($row, ['treating_doctor_team', 'treating_doctorteam', 'treating_doctor'], '')) ?: null,
                'treating_doctor_speciality' => trim($this->getValue($row, ['treating_doctor_speciality'], '')) ?: null,
                'treating_department'      => trim($this->getValue($row, ['treating_department', 'department'], '')) ?: null,
                'treating_sub_department'  => trim($this->getValue($row, ['treating_sub_department'], '')) ?: null,
                'billing_category'         => trim($this->getValue($row, ['billing_category'], '')) ?: null,
                'amount'                   => $amount,
                'discount_amount'          => round($discount, 2),
                'net_amount'               => $netAmount,
                'quantity'                 => $quantity,
                'payment_mode'             => trim($this->getValue($row, ['settlement_payment_modes', 'payment_mode', 'payment_method'], '')) ?: null,
                'status'                   => $this->normalizeStatus($row['status'] ?? null),
                'created_at'               => now(),
                'updated_at'               => now(),
            ];
        }

        /*
         * Bulk insert in chunks.
         */
        if (!empty($insert)) {

            foreach (array_chunk($insert, 500) as $chunk) {
                BillItem::insert(\App\Support\TenantContext::stamp($chunk));
            }

            $this->rowCount += count($insert);
        }
    }

    public function chunkSize(): int
    {
        return 1000;
    }

    public static function quantityError(string $token): ?string
    {
        return match (true) {
            ! preg_match('/^[+-]?[0-9]+(?:\.0+)?$/D', $token) => 'Quantity must be a non-blank whole number.',
            $token < -2147483648 || $token > 2147483647 => 'Quantity is outside the signed INT range.',
            default => null,
        };
    }

    private function getValue($row, array $keys, $default = 0)
    {
        if ($row instanceof \Illuminate\Support\Collection) {
            $row = $row->all();
        }

        if (!is_array($row)) {
            return $default;
        }

        /*
         * First try exact keys.
         */
        foreach ($keys as $key) {

            if (
                array_key_exists($key, $row) &&
                trim((string) $row[$key]) !== ''
            ) {
                return $row[$key];
            }
        }

        $normalized = [];
        if (is_array($row)) {
            foreach ($row as $rk => $rv) {
                $key = strtolower(str_replace([' ', '-', '_', '/'], '', $rk));
                $normalized[$key] = $rv;
            }
        }
        foreach ($keys as $k) {
            $nk = strtolower(str_replace([' ', '-', '_', '/'], '', $k));
            if (array_key_exists($nk, $normalized) && trim((string)$normalized[$nk]) !== '') {
                return $normalized[$nk];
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
