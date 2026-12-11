<?php

namespace App\Services\BusinessReview;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Ledger and encounter inputs from existing local imports. The operator supplies a
 * signed contract for one facility/day. Missing keys or ambiguous attribution
 * stop publication of the batch. All identifiers are scoped to the selected day.
 */
final class VerifiedLocalExtract
{
    public function entries(int $tenant, string $branch, string $day, array $contract): iterable
    {
        Validator::make($contract, ['tenant_id' => 'required|integer', 'branch' => 'required|string', 'day' => 'required|date_format:Y-m-d',
            'sources' => 'required|array|min:1', 'sources.*' => 'distinct|in:billing,ip,er,receipts,surgery', 'approval_reference' => 'required|string',
            'mri_codes' => 'sometimes|array', 'refund_basis' => [Rule::requiredIf(in_array('billing', $contract['sources'] ?? [], true)), 'in:signed,positive_magnitude']])->validate();
        if ((int) $contract['tenant_id'] !== $tenant || $contract['branch'] !== $branch || $contract['day'] !== $day) {
            throw new \DomainException('The approved contract does not cover this branch/day.');
        }
        $base = fn ($table, $date) => DB::table($table)->where('tenant_id', $tenant)->where('branch', $branch)->whereNull('deleted_at')->whereDate($date, $day);
        $row = fn ($metric, $value, $id, $dims) => ['tenant_id' => $tenant, 'branch' => $branch, 'day' => $day, 'metric' => $metric, 'value' => $value, 'source_record' => $id] + $dims +
            ['entity' => $branch, 'speciality' => '', 'department' => '', 'patient_category' => '', 'revenue_category' => ''];
        if (in_array('billing', $contract['sources'], true)) {
            $op = [];
            foreach ($base('bill_items', 'bill_date')->orderBy('id')->cursor() as $bill) {
                if ($bill->status === 'Cancelled') {
                    continue;
                }
                if (! in_array($bill->status, ['Sale', 'Refund'], true)) {
                    throw new \DomainException('Unclassified bill status.');
                }
                $dims = ['department' => $bill->treating_department ?? '', 'speciality' => $bill->treating_doctor_speciality ?: 'Unmapped',
                    'patient_category' => $bill->patient_type ?? '', 'revenue_category' => $bill->billing_category ?? ''];
                $signed = fn ($v) => $bill->status === 'Refund' && $contract['refund_basis'] === 'positive_magnitude' ? -abs((float) $v) : (float) $v;
                $id = 'bill_items/'.$bill->id;
                yield $row('gross_revenue', $signed($bill->amount), $id, $dims);
                yield $row('net_revenue', $signed($bill->net_amount), $id, $dims);
                if (in_array($bill->patient_type, ['OP', 'IP', 'ER'], true)) {
                    yield $row(strtolower($bill->patient_type).'_revenue', $signed($bill->net_amount), $id, $dims);
                }
                if ($bill->patient_type === 'IP' && $bill->service_type === 'Pharmacy') {
                    yield $row('ip_pharmacy_revenue', $signed($bill->net_amount), $id, $dims);
                }
                if (in_array($bill->service_item_code, $contract['mri_codes'] ?? [], true)) {
                    yield $row('billed_mri_units', $bill->status === 'Refund' ? -(int) $bill->quantity : (int) $bill->quantity, $id, $dims);
                }
                if ($bill->status === 'Sale' && $bill->patient_type === 'OP') {
                    if (! trim((string) $bill->visit_id)) {
                        throw new \DomainException('Billed OP visit has no encounter ID.');
                    }
                    unset($dims['revenue_category']);
                    if (isset($op[$bill->visit_id]) && $op[$bill->visit_id] !== $dims) {
                        throw new \DomainException('Ambiguous OP attribution. Supply an approved encounter extract.');
                    }
                    $op[$bill->visit_id] = $dims;
                }
            }
            // A later bill for the same encounter must not add a second visit to the monthly sum.
            foreach (array_chunk(array_keys($op), 500) as $visits) {
                $prior = DB::table('bill_items')->where('tenant_id', $tenant)->where('branch', $branch)
                    ->whereNull('deleted_at')->where('patient_type', 'OP')->where('status', 'Sale')
                    ->where('bill_date', '<', $day)->whereIn('visit_id', $visits)->distinct()->pluck('visit_id')->flip();
                foreach ($visits as $visit) {
                    if (! $prior->has($visit)) {
                        yield $row('op_volume', 1, 'op/'.hash('sha256', (string) $visit), $op[$visit]);
                    }
                }
            }
        }
        yield from EncounterAnalyticsService::entries($contract, $base, $row);
        if (in_array('surgery', $contract['sources'], true)) {
            $fields = $contract['case_key'] ?? [];
            $statuses = $contract['completed_surgery_statuses'] ?? [];
            if (! $statuses || ! in_array('admission_no', $fields, true) || ! in_array('surgery_start', $fields, true)
                || array_diff($fields, ['admission_no', 'surgery_start', 'ot_name'])) {
                throw new \DomainException('A verified case key and completed statuses are required for local OT records.');
            }
            $cases = [];
            foreach ($base('surgeries', 'surgery_date')->whereIn('status', $statuses)->orderBy('id')->cursor() as $procedure) {
                $identity = array_map(fn ($field) => trim((string) $procedure->$field), $fields);
                if (in_array('', $identity, true)) {
                    throw new \DomainException('An OT case key is incomplete.');
                }
                $key = hash('sha256', json_encode($identity));
                $dims = ['department' => $procedure->surgery_department ?? '', 'patient_category' => $procedure->patient_type ?? ''];
                if (isset($cases[$key]) && $cases[$key] !== $dims) {
                    throw new \DomainException('Conflicting case attribution.');
                }
                $cases[$key] = $dims;
            }
            foreach ($cases as $key => $dims) {
                yield $row('surgeries', 1, 'case/'.$key, $dims);
            }
        }
        if (in_array('receipts', $contract['sources'], true)) {
            $types = $contract['receipt_types'] ?? [];
            if (! $types) {
                throw new \DomainException('Approved receipt transaction types required.');
            }
            foreach ($base('cashier_collections', 'collection_date')->whereIn('transaction_type', $types)->cursor() as $tender) {
                // Each signed tender amount is additive. Do not join a receipt total to tender rows.
                yield $row('collections', $tender->paid_amount, 'cashier_collections/'.$tender->id,
                    ['department' => $tender->user_department ?? '', 'patient_category' => $tender->patient_type ?? '']);
            }
        }
    }
}
