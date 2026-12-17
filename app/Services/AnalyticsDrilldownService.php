<?php

namespace App\Services;

use App\Models\BillItem;
use App\Models\CashierCollection;
use App\Models\ErAdmission;
use App\Models\IpAdmission;
use App\Models\Surgery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

class AnalyticsDrilldownService
{
    public function paginate(
        string $type,
        array|string $branches,
        string $from,
        string $to,
        array $filters,
        int $perPage = 25
    ): LengthAwarePaginator {
        $query = match ($type) {
            'bills', 'op-revenue', 'ip-revenue', 'er-revenue' => $this->billRows($type, $branches, $from, $to, $filters),
            'op-visits' => $this->opVisits($branches, $from, $to, $filters),
            'er-visits' => ErAdmission::forBranch($branches)
                ->applyFilters($filters)
                ->whereBetween('admission_date', [$from, $to])
                ->select([
                    'id', 'branch', 'admission_date as event_date', 'admission_no', 'uhid',
                    'patient_name', 'admission_type', 'treating_department', 'doctor_name as treating_doctor',
                    'ward', 'payer_name', 'status', 'actual_los',
                ]),
            'admissions' => IpAdmission::forBranch($branches)
                ->applyFilters($filters)
                ->whereBetween('admission_date', [$from, $to])
                ->select([
                    'id', 'branch', 'admission_date as event_date', 'admission_no', 'uhid',
                    'patient_name', 'admission_type', 'treating_department', 'treating_doctor',
                    'ward', 'payer_name', 'discharge_date', 'actual_los',
                ]),
            'discharges' => IpAdmission::forBranch($branches)
                ->applyFilters($filters)
                ->dischargedBetween($from, $to)
                ->select([
                    'id', 'branch', 'discharge_date as event_date', 'admission_no', 'uhid',
                    'patient_name', 'discharge_type', 'treating_department', 'treating_doctor',
                    'ward', 'payer_name', 'admission_date', 'actual_los',
                ]),
            'collections' => CashierCollection::forBranch($branches)
                ->applyFilters($filters)
                ->whereBetween('collection_date', [$from, $to])
                ->select([
                    'id', 'branch', 'collection_date as event_date', 'receipt_no', 'uhid',
                    'patient_name', 'visit_id', 'patient_type', 'payment_mode', 'payer_name',
                    'transaction_category', 'paid_amount',
                ]),
            'surgeries' => Surgery::forBranch($branches)
                ->applyFilters($filters)
                ->whereBetween('surgery_date', [$from, $to])
                ->select([
                    'id', 'branch', 'surgery_date as event_date', 'admission_no', 'uhid',
                    'patient_name', 'surgery_name', 'surgery_category', 'surgery_department',
                    'performing_surgeon', 'ot_name', 'status',
                ]),
            default => throw new InvalidArgumentException("Unknown drill-down type [{$type}]."),
        };

        return $query
            ->orderByDesc('event_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    private function billRows(string $type, array|string $branches, string $from, string $to, array $filters): Builder
    {
        $query = BillItem::forBranch($branches)->applyFilters($filters)
            ->whereBetween('bill_date', [$from, $to]);

        if ($type === 'bills') {
            $query->netRevenue();
        } else {
            $query->encounterRevenue()->where('patient_type', strtoupper(substr($type, 0, 2)));
        }

        return $query->select([
            'id', 'branch', 'bill_date as event_date', 'bill_no', 'uhid', 'patient_name',
            'visit_id', 'patient_type', 'treating_department', 'treating_doctor',
            'service_type', 'service_item_name', 'payer_name', 'status', 'net_amount',
        ]);
    }

    private function opVisits(array|string $branches, string $from, string $to, array $filters): Builder
    {
        $bills = BillItem::forBranch($branches)->applyFilters($filters)
            ->whereBetween('bill_date', [$from, $to]);

        return BillItem::opVisitRepresentatives($bills)->select([
            'id', 'branch', 'bill_date as event_date', 'visit_id', 'uhid',
            'patient_name', 'treating_department', 'treating_doctor', 'payer_name',
        ]);
    }
}
