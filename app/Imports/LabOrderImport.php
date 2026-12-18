<?php

namespace App\Imports;

use App\Enums\Branch;
use DateTimeImmutable;

class LabOrderImport
{
    protected const SERVICE = 'service_name';
    protected const DATE = 'service_date';

    public function __construct(private Branch $branch, private string $date) {}

    public static function reportDate(array $row): ?string
    {
        return self::parseDate($row[static::DATE] ?? null)?->format('Y-m-d');
    }

    private static function parseDate(?string $value): ?DateTimeImmutable
    {
        $value = strtolower(trim((string) $value));
        foreach (['d/m/Y, h:i a', 'd/m/Y', 'Y-m-d H:i:s', 'Y-m-d'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date && $date->format($format) === $value) {
                return $date;
            }
        }
        return null;
    }

    public function mapRow(array $row): ?array
    {
        $text = fn ($key) => trim((string) ($row[$key] ?? '')) ?: null;
        $item = ['branch' => $this->branch->value, 'order_date' => $this->date];
        $mapping = [
            'uhid' => 'uhid', 'accession_no' => 'accession_no', 'order_no' => 'order_no',
            'service_name' => static::SERVICE, 'service_code' => 'service_code', 'profile_code' => 'profile_code',
            'patient_type' => 'patient_type', 'gender' => 'gender', 'age' => 'age',
            'department' => 'department_name', 'sub_department' => 'sub_department_name',
            'ordering_department' => 'ordering_doctor_department', 'doctor' => 'treatingordering_doctor',
            'payer_name' => 'payer_name', 'payer_group' => 'payer_group', 'stage' => 'stage', 'status' => 'status',
            'outsource' => 'is_out_source', 'insource' => 'is_insourced', 'sample_type' => 'sample_type',
            'machine_name' => 'machine_name', 'room_name' => 'room_name', 'collection_mode' => 'collection_mode',
            'booking_source' => 'booking_source', 'tat_delay' => 'tat_delay',
        ];
        foreach ($mapping as $column => $key) {
            $item[$column] = $text($key);
        }
        if (!$item['service_name'] || (!$item['accession_no'] && !$item['order_no'])) {
            return null;
        }
        $item['doctor'] ??= $text('treating_ordering_doctor');
        $dates = [
            'booked_at' => ['booking_date_and_time', 'creation_datetime', 'booking_date_time'],
            'collected_at' => ['sample_collection_datetime', 'sample_collection_date_time'],
            'dispatched_at' => ['dispatched_datetime', 'dispatched_date_time'],
            'acknowledged_at' => ['acknowledge_date_time'],
            'processed_at' => ['processed_datetime', 'processed_date_time'],
            'checkin_at' => ['check_in_datetime', 'check_in_date_time'],
            'scan_in_at' => ['scan_in_datetime', 'scan_in_date_time'],
            'scan_out_at' => ['scan_out_datetime', 'scan_out_date_time'],
            'result_at' => ['result_entry_date_time'],
            'verified_at' => ['result_verified_datetime', 'result_verified_date_time'],
            'uploaded_at' => ['report_uploaded_datetime', 'report_uploaded_date_time'],
        ];
        foreach ($dates as $column => $keys) {
            $item[$column] = null;
            foreach ($keys as $key) {
                if ($value = self::parseDate($text($key))) {
                    // Date-only fields cannot provide a turnaround duration.
                    if (str_contains((string) $text($key), ':')) {
                        $item[$column] = $value->format('Y-m-d H:i:s');
                        break;
                    }
                }
            }
        }
        $item['tat_minutes'] = $this->minutes($item['acknowledged_at'], $item['verified_at']);
        $item['processing_minutes'] = $this->minutes($item['acknowledged_at'], static::SERVICE === 'service_item_name' ? $item['scan_out_at'] : $item['result_at']);
        $item['identity'] = hash('sha256', json_encode([$item['uhid'], $item['accession_no'], $item['order_no'],
            $item['service_code'] ?? $item['service_name'], $item['profile_code'], $this->date], JSON_THROW_ON_ERROR));
        $item['fingerprint'] = hash('sha256', json_encode($item, JSON_THROW_ON_ERROR));
        return $item;
    }

    private function minutes(?string $from, ?string $to): ?int
    {
        if (!$from || !$to) {
            return null;
        }
        $seconds = strtotime($to) - strtotime($from);
        return $seconds >= 0 ? (int) floor($seconds / 60) : null;
    }
}
