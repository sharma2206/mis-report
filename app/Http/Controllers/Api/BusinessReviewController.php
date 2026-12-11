<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BusinessReviewRequest as Request;
use App\Http\Resources\BusinessReviewResource;
use App\Services\BusinessReview\BusinessReviewOverviewService;
use App\Services\BusinessReview\ReportingReconciliationService;
use App\Services\BusinessReview\ReviewMetrics;
use App\Services\BusinessReview\TargetAchievementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BusinessReviewController extends Controller
{
    public function report(Request $r, string $section, BusinessReviewOverviewService $service, TargetAchievementService $targets)
    {
        $scope = $r->scope();
        $report = $service->report($section, $scope);
        $report['period_note'] = null;
        if ($section === 'collections' && $scope['from'] <= '2026-09-30' && $scope['to'] >= '2026-09-01') {
            $report['period_note'] = 'The September 206th BRM collections schedule closes on 21 September. Select 1–21 September to compare with slide 24.';
        }
        if (in_array($section, ['overview', 'revenue'], true) && $scope['from'] <= '2026-08-31' && $scope['to'] >= '2026-08-01') {
            $report['period_note'] = 'The August group revenue control differs between slides 6 and 29. Compare the approved publication revision before sign-off.';
        }
        if ($section === 'targets') {
            $report['revisions'] = $targets->history($scope)->paginate($r->perPage());
            $report['target_metrics'] = TargetAchievementService::METRICS;
        }

        return new BusinessReviewResource($report);
    }

    public function reconciliations(Request $r, ReportingReconciliationService $s, BusinessReviewOverviewService $reports)
    {
        $f = $r->scope();
        $measures = $reports->report('overview', $f)['measures'];
        $batches = DB::table('brm_batches')->where('tenant_id', $f['tenant'])->whereIn('branch_id', array_keys($f['branches']))
            ->where('current', true)->whereBetween('day', [$f['from'], $f['to']])->distinct()->orderBy('revision')->pluck('revision');
        $live = [];
        foreach (array_unique(array_merge(...array_values(ReviewMetrics::SECTIONS))) as $metric) {
            $value = $measures[$metric] ?? null;
            $live[] = ['metric' => $metric, 'period' => $f['from'].' – '.$f['to'], 'branch' => implode(', ', $f['branches']),
                'reference_value' => null, 'source_value' => $value, 'variance' => null, 'batch_reference' => $value === null ? null : $batches->implode(', '),
                'definition' => ReviewMetrics::definition($metric), 'status' => $value === null ? 'Pending Source Data' : 'Not Verified',
                'owner' => in_array($metric, ['ip_volume', 'op_volume', 'er_volume', 'elective', 'emergency', 'discharges', 'surgeries', 'alos', 'average_census', 'occupancy'], true) ? 'Operations' : 'Finance',
                'approval_status' => 'Pending'];
        }

        return ['rows' => $s->records($f)->select('*')->selectRaw('source_value - reference_value AS variance')->orderBy('period_from')->orderBy('metric')->paginate($r->perPage()),
            'live' => $live, 'published_differences' => $s->publishedDifferences($f), 'branches' => $f['branches'], 'statuses' => $s::STATUSES];
    }

    public function evidence(Request $r)
    {
        $f = $r->scope();
        $q = DB::table('brm_snapshots as s')->join('brm_batches as b', 's.batch_id', '=', 'b.id')
            ->where('b.tenant_id', $f['tenant'])->whereIn('b.branch_id', array_keys($f['branches']))->where('b.current', true)
            ->whereBetween('b.day', [$f['from'], $f['to']])->when($f['dept_restricted'], fn ($q) => $q->whereIn('s.department', $f['departments']));
        foreach (['speciality', 'entity', 'patient_category', 'revenue_category'] as $dim) {
            if (! empty($f[$dim])) {
                $q->where('s.'.$dim, $f[$dim]);
            }
        }
        $metric = $r->validate(['metric' => ['nullable', Rule::in(ReviewMetrics::INPUTS)]])['metric'] ?? null;

        return $q->when($metric, fn ($q, $v) => $q->where('s.metric', $v))->select('b.day', 'b.branch_id', 'b.revision', 's.source_record', 's.metric', 's.value', 's.department', 's.speciality')
            ->orderBy('b.day')->orderBy('s.id')->paginate($r->perPage());
    }

    public function review(Request $r, int $id, ReportingReconciliationService $s)
    {
        $v = $r->validate(['status' => ['required', Rule::in($s::STATUSES)], 'batch_reference' => 'nullable|string|max:100',
            'source_value' => 'nullable|numeric|decimal:0,4', 'source_metric' => 'nullable|string|max:64', 'explanation' => 'nullable|string|max:4000', 'approval_reference' => 'nullable|string|max:200']);
        $s->review($r->scope(), $id, $v, $r->user()->id);

        return ['status' => $v['status']];
    }
}
