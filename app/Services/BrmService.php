<?php

namespace App\Services;

use App\Models\BillItem;
use App\Models\ErAdmission;
use App\Models\IpAdmission;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class BrmService
{
    /**
     * Fetch and transform all bill_items data needed for the BRM Excel export.
     * Returns structured arrays ready for the three BRM sheet classes.
     */
    public function buildBrmData(string $branch, string $from, string $to, ?bool $ibr = null): array
    {
        // An unspecified payer split preserves the full-branch export for existing callers.
        $bills = BillItem::query()
            ->where('branch', $branch)
            ->whereBetween('bill_date', [$from, $to])
            ->when($ibr !== null, fn($query) => $query->forIbrPayers($ibr));

        $admissions = [
            'ER' => $this->admissionDoctors(ErAdmission::query(), $bills, $branch, 'ER', 'doctor_name', 'doctor_speciality'),
            'IP' => $this->admissionDoctors(IpAdmission::query(), $bills, $branch, 'IP', 'admitting_doctor', 'admitting_doctor_speciality'),
        ];
        $items = (clone $bills)
            ->netRevenue()
            ->whereIn('patient_type', ['ER', 'IP', 'OP'])
            ->selectRaw("tenant_id, patient_type, treating_doctor, treating_doctor_speciality, service_type,
                CASE WHEN patient_type IN ('ER', 'IP') THEN visit_id END AS admission_visit,
                CASE WHEN patient_type = 'OP' AND LOWER(service_type) LIKE '%consultation%' THEN TRIM(service_item_name) END AS consultation_item,
                SUM(net_amount) AS total_amt, SUM(quantity) AS total_quantity,
                MAX(CASE WHEN status IN ('Sale', 'Active') THEN 1 ELSE 0 END) AS has_sale")
            ->groupBy('tenant_id', 'patient_type', 'treating_doctor', 'treating_doctor_speciality', 'service_type', 'admission_visit', 'consultation_item')
            ->cursor();

        $erip        = [];
        $opServices  = [];
        $opConsult   = [];
        $specialities = [];
        $eripSpecialities = [];
        $erVisits = [];
        $erCols = [];
        $ipCols = [];
        $opCols = [];

        foreach ($items as $item) {
            $type = strtoupper($item->patient_type ?? '');
            $svc  = $item->service_type ?? 'Other';
            $amt  = (float) $item->total_amt;
            $doc  = $item->treating_doctor ?? '';
            $spec = $item->treating_doctor_speciality ?? '';

            if (isset($admissions[$type])) {
                $visit = strtoupper(trim($item->admission_visit ?? ''));
                $admission = $admissions[$type]->get($item->tenant_id)?->get($visit);
                $doc = $admission->doctor ?? trim($doc);
                if ($doc === '') {
                    continue;
                }

                if ($admission?->speciality) {
                    $eripSpecialities[$doc] = $admission->speciality;
                } elseif ($spec && strcasecmp($doc, trim($item->treating_doctor ?? '')) === 0) {
                    $eripSpecialities[$doc] ??= $spec;
                }
                $section = strtolower($type);
                $erip[$doc][$section][$svc] = ($erip[$doc][$section][$svc] ?? 0) + $amt;
                if ($type === 'ER') {
                    $erCols[$svc] = true;
                    if ($item->has_sale && $visit !== '') {
                        $erVisits[$doc][$item->tenant_id . ':' . $visit] = true;
                    }
                } else {
                    $ipCols[$svc] = true;
                }
                continue;
            }

            if (trim($doc) !== '' && $spec) {
                $specialities[$doc] ??= $spec;
            }
            if (stripos($svc, 'consultation') !== false) {
                // Doctor-named consultation items identify the consultant on the charge.
                $consultationItem = $item->consultation_item ?? '';
                if (preg_match('/^dr(?:\.\s*|\s+)\S/i', $consultationItem)) {
                    $doc = $consultationItem;
                }
                if (trim($doc) === '') {
                    continue;
                }
                $opConsult[$doc]['count'] = ($opConsult[$doc]['count'] ?? 0) + (int) $item->total_quantity;
                $opConsult[$doc]['amount'] = ($opConsult[$doc]['amount'] ?? 0) + $amt;
            } elseif (trim($doc) !== '') {
                $opServices[$doc][$svc] = ($opServices[$doc][$svc] ?? 0) + $amt;
                $opCols[$svc] = true;
            }
        }

        // IP volume is based on discharge date, including admissions without a bill.
        $ipCounts = [];
        foreach ($this->ipDischarges($branch, $from, $to, $ibr) as $admission) {
            $doc = $admission->doctor;
            $ipCounts[$doc] = ($ipCounts[$doc] ?? 0) + 1;
            if ($admission->speciality) {
                $eripSpecialities[$doc] ??= $admission->speciality;
            }
        }

        $knownSpecialities = array_replace($eripSpecialities, $specialities);
        $doctorKey = fn (string $name) => strtoupper(preg_replace('/[.\s]+/', '', $name));
        $specialitiesByName = [];
        foreach ($knownSpecialities as $doc => $speciality) {
            $specialitiesByName[$doctorKey($doc)] ??= $speciality;
        }
        $missingSpecialities = [];
        foreach (array_keys($opConsult) as $doc) {
            $speciality = $knownSpecialities[$doc] ?? $specialitiesByName[$doctorKey($doc)] ?? null;
            if ($speciality) {
                $specialities[$doc] = $speciality;
            } else {
                $missingSpecialities[$doc] = $doctorKey($doc);
            }
        }
        if ($missingSpecialities !== []) {
            $earlierBilling = BillItem::forBranch($branch)
                ->where('bill_date', '<', $from)
                ->whereIn('treating_doctor', array_keys($missingSpecialities))
                ->where('treating_doctor_speciality', '!=', '')
                ->orderByDesc('bill_date')->orderByDesc('id')
                ->get(['treating_doctor', 'treating_doctor_speciality']);
            foreach ($earlierBilling as $bill) {
                $specialitiesByName[$doctorKey($bill->treating_doctor)] ??= $bill->treating_doctor_speciality;
            }
            foreach ($missingSpecialities as $doc => $name) {
                $specialities[$doc] = $specialitiesByName[$name] ?? '';
            }
        }

        $erColsArr = array_keys($erCols);
        sort($erColsArr);
        $ipColsArr = array_keys($ipCols);
        sort($ipColsArr);
        $opColsArr = array_keys($opCols);
        sort($opColsArr);

        return [
            'erip'         => $erip,
            'opServices'   => $opServices,
            'opConsult'    => $opConsult,
            'specialities' => $specialities,
            'eripSpecialities' => $eripSpecialities,
            'erCols'       => $erColsArr,
            'ipCols'       => $ipColsArr,
            'opCols'       => $opColsArr,
            'erCounts'     => array_map('count', $erVisits),
            'ipCounts'     => $ipCounts,
        ];
    }

    private function ipDischarges(string $branch, string $from, string $to, ?bool $ibr): Collection
    {
        return IpAdmission::forBranch($branch)
            ->where('discharge_date', '>=', $from)
            ->where('discharge_date', '<', CarbonImmutable::parse($to)->addDay()->toDateString())
            ->where('admission_no', '!=', '')
            ->whereRaw("NULLIF(TRIM(admitting_doctor), '') IS NOT NULL")
            ->when($ibr !== null, fn (Builder $query) => $query->forIbrPayers($ibr))
            ->orderBy('id')
            ->select('tenant_id', 'admission_no')
            ->selectRaw("TRIM(admitting_doctor) AS doctor, NULLIF(TRIM(admitting_doctor_speciality), '') AS speciality")
            ->get()
            ->keyBy(fn ($row) => $row->tenant_id . ':' . strtoupper(trim($row->admission_no)));
    }

    private function admissionDoctors(
        Builder $admissions,
        Builder $bills,
        string $branch,
        string $patientType,
        string $doctor,
        string $speciality,
    ): Collection {
        // Bill dates set the period. For repeated admissions, keyBy keeps the latest named record.
        return $admissions
            ->where('branch', $branch)
            ->whereRaw("NULLIF(TRIM($doctor), '') IS NOT NULL")
            ->whereIn('admission_no', (clone $bills)->where('patient_type', $patientType)->select('visit_id'))
            ->orderBy('id')
            ->select('tenant_id', 'admission_no')
            ->selectRaw("TRIM($doctor) AS doctor, NULLIF(TRIM($speciality), '') AS speciality")
            ->get()
            ->groupBy('tenant_id')
            ->map(fn(Collection $rows) => $rows->keyBy(fn($row) => strtoupper(trim($row->admission_no))));
    }
}
