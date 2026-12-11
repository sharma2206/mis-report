<?php

namespace App\Services\BusinessReview;

final class EncounterAnalyticsService
{
    public static function entries(array $contract, callable $base, callable $row): iterable
    {
        foreach (['ip', 'er'] as $type) {
            if (! in_array($type, $contract['sources'], true)) {
                continue;
            }
            $statuses = $contract[$type.'_statuses'] ?? [];
            if (! $statuses) {
                throw new \DomainException('Specify the approved active encounter statuses.');
            }
            $table = $type.'_admissions';
            $events = ['admission_date' => $type.'_volume'];
            if ($type === 'ip') {
                $events['discharge_date'] = 'discharges';
            }
            foreach ($events as $date => $metric) {
                $seen = [];
                foreach ($base($table, $date)->whereIn('status', $statuses)->orderBy('id')->cursor() as $event) {
                    $key = trim((string) $event->admission_no);
                    if ($key === '') {
                        throw new \DomainException('Missing admission number.');
                    }
                    $dims = ['department' => $event->treating_department ?? '', 'speciality' => ($event->treating_doctor_speciality ?? $event->doctor_speciality ?? '') ?: 'Unmapped', 'patient_category' => strtoupper($type)];
                    $fingerprint = [$dims, $event->admission_type, $event->actual_los];
                    if (isset($seen[$key])) {
                        if ($seen[$key] !== $fingerprint) {
                            throw new \DomainException('Ambiguous admission history.');
                        }

                        continue;
                    }
                    $seen[$key] = $fingerprint;
                    $id = $table.'/'.hash('sha256', $key);
                    yield $row($metric, 1, $id, $dims);
                    if ($metric === 'discharges') {
                        if ($event->actual_los === null) {
                            throw new \DomainException('Discharge LOS is missing.');
                        }
                        yield $row('stay_days', $event->actual_los, $id, $dims);
                    }
                    if ($metric === 'ip_volume' && isset($contract['admission_types'])) {
                        $class = $contract['admission_types'][$event->admission_type] ?? null;
                        if (! in_array($class, ['elective', 'emergency'], true)) {
                            throw new \DomainException('Unmapped admission classification.');
                        }
                        yield $row($class, 1, $id, $dims);
                    }
                }
            }
        }
    }
}
