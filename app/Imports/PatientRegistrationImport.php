<?php

namespace App\Imports;

use App\Enums\Branch;
use DateTimeImmutable;
use DomainException;

class PatientRegistrationImport
{
    public function __construct(private Branch $branch, private string $date) {}

    public static function reportDate(array $row): ?string
    {
        return self::timestamp($row['registration_date_and_time'] ?? null)?->format('Y-m-d');
    }

    private static function timestamp(?string $raw): ?DateTimeImmutable
    {
        $value = strtolower(trim((string) $raw));
        foreach (['d/m/Y, h:i a', 'd/m/Y, g:i a', 'Y-m-d H:i:s', 'Y-m-d H:i', 'd/m/Y H:i:s'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date && $date->format($format) === $value) {
                return $date;
            }
        }
        return null;
    }

    public function mapRow(array $row): ?array
    {
        $text = fn (string $key) => trim((string) ($row[$key] ?? '')) ?: null;
        $uhid = $text('uhid');
        if (!$uhid) {
            return null;
        }

        $facility = $text('facility_name');
        if (!$facility || !str_contains(mb_strtolower($facility), $this->branch->value)) {
            throw new DomainException('Facility name does not match the selected branch.');
        }

        $registered = self::timestamp($text('registration_date_and_time'));
        if (!$registered || $registered->format('Y-m-d') !== $this->date) {
            throw new DomainException('Invalid registration timestamp.');
        }

        $item = [
            'branch' => $this->branch->value,
            'registration_date' => $this->date,
            'registered_at' => $registered->format('Y-m-d H:i:s'),
            'uhid' => mb_strtoupper($uhid),
            'age_years' => $this->ageYears($text('age')),
            'facility_name' => $facility,
        ];

        foreach (['registration_type', 'gender', 'status', 'city', 'state', 'country', 'postal_code',
            'nationality', 'marital_status', 'payer_type', 'payer_name', 'payer_group', 'payer_sub_group',
            'lead_source', 'lead_source_name', 'referral_type', 'registered_by', 'registration_location',
            'patient_type', 'registration_fee', 'vip', 'dnd'] as $field) {
            $item[$field] = $text($field);
        }
        $item['department'] = $text('created_by_department');
        $item['sub_department'] = $text('created_by_sub_department');
        if (in_array(mb_strtolower((string) $item['state']), ['tamilnadu', 'tamil nadu'], true)) {
            $item['state'] = 'Tamil Nadu';
        }
        if (in_array(mb_strtolower((string) $item['city']), ['kancheepuram', 'kanchipuram'], true)) {
            $item['city'] = 'Kancheepuram';
        }
        $item['has_mobile'] = $text('mobile_number') !== null;
        $item['has_email'] = $text('email_address') !== null;
        $item['has_whatsapp'] = $text('whatsapp_number') !== null;
        $item['abha_linked'] = $text('abha_linked_on') !== null;
        $item['fingerprint'] = hash('sha256', json_encode($item, JSON_THROW_ON_ERROR));
        return $item;
    }

    private function ageYears(?string $value): ?int
    {
        if (preg_match('/^(\d+)\s*(?:y|years?)\b/i', (string) $value, $matches)) {
            return (int) $matches[1] <= 130 ? (int) $matches[1] : null;
        }
        if (preg_match('/^\d+\s*(?:m|d|months?|days?)\b/i', (string) $value)) {
            return 0;
        }
        return null;
    }
}
