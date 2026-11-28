<?php

namespace App\Services\BusinessReview;

use Illuminate\Support\Facades\DB;

class ReportingReconciliationService
{
    public const STATUSES = ['Not Verified', 'Pending Source Data', 'Variance Detected', 'Awaiting Business Approval', 'Reconciled', 'Rejected'];

    public function records(array $f)
    {
        return DB::table('brm_reconciliations')->where('tenant_id', $f['tenant'])->whereIn('branch_id', array_keys($f['branches']))
            ->when($f['dept_restricted'], fn ($q) => $q->whereIn('department', $f['departments']))
            ->where('period_from', '>=', $f['from'])->where('period_to', '<=', $f['to']);
    }

    public function review(array $f, int $id, array $v, int $actor): void
    {
        DB::transaction(function () use ($f, $id, $v, $actor) {
            $row = $this->records($f)->where('id', $id)->lockForUpdate()->firstOrFail();
            if (isset($v['source_value'])) {
                $verified = DB::table('brm_batches')->where('tenant_id', $f['tenant'])->where('branch_id', $row->branch_id)
                    ->whereBetween('day', [$row->period_from, $row->period_to])->where('revision', $v['batch_reference'] ?? '')->exists();
                abort_unless($verified, 422, 'A verified batch revision within this scope is required.');
            }
            if ($v['status'] === 'Reconciled') {
                abort_if(! isset($v['source_value']) || empty($v['approval_reference']) || empty($v['explanation']), 422, 'Source value, close approval and variance disposition are required.');
                $metric = $v['source_metric'] ?? null;
                abort_unless(in_array($metric, array_merge(ReviewMetrics::INPUTS, ...array_values(ReviewMetrics::SECTIONS)), true), 422, 'Choose the verified source metric.');
                $scope = array_merge($f, ['branches' => [$row->branch_id => $f['branches'][$row->branch_id]], 'from' => $row->period_from, 'to' => $row->period_to]);
                $actual = app(BusinessReviewOverviewService::class)->report('overview', $scope)['measures'][$metric] ?? null;
                abort_if($actual === null || round((float) $v['source_value'], 4) !== round((float) $actual, 4), 422, 'Verified source coverage and an exact match to the scoped calculation are required.');
                $v['explanation'] .= ' | Calculation: '.$metric.'; scope: '.json_encode(array_intersect_key($scope, array_flip(['department', 'speciality', 'patient_category', 'revenue_category', 'entity'])));
            }
            $v['approval_status'] = match ($v['status']) {
                'Reconciled' => 'Approved','Rejected' => 'Rejected',default => 'Pending'
            };
            $v['explanation'] = trim(($v['explanation'] ?? '').' '.($v['approval_reference'] ?? ''));
            unset($v['approval_reference'],$v['source_metric']);
            DB::table('brm_reconciliations')->where('id', $id)->update($v + ['reviewed_by' => $actor, 'updated_at' => now()]);
        });
    }

    public function publishedDifferences(array $scope): array
    {
        $comparisons = ['OP volume' => 'OP volume', 'OP revenue' => 'OP revenue', 'IP revenue' => 'Specialty revenue subtotal', 'IP volume' => 'Specialty volume subtotal'];
        $controls = $this->records($scope)->whereNotNull('reference_value')->get()
            ->groupBy(fn ($r) => json_encode([$r->branch_id, $r->department, $r->period_from, $r->period_to]));
        $differences = [];
        foreach ($controls as $period) {
            $trend = $period->where('definition', 'Monthly trend')->keyBy('metric');
            $schedule = $period->where('definition', 'Specialty performance')->keyBy('metric');
            foreach ($comparisons as $metric => $other) {
                $a = $trend->get($metric);
                $b = $schedule->get($other);
                if (! $a || ! $b || $a->reference_value === $b->reference_value) {
                    continue;
                }
                $differences[] = ['metric' => $metric, 'branch' => $scope['branches'][$a->branch_id], 'period' => $a->period_from.' – '.$a->period_to,
                    'trend_reference' => (float) $a->reference_value, 'speciality_reference' => (float) $b->reference_value,
                    'published_difference' => round($a->reference_value - $b->reference_value, 4), 'slides' => $a->reference.' / '.$b->reference];
            }
        }

        return $differences;
    }
}
