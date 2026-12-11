<?php

namespace App\Services\BusinessReview;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class BusinessReviewOverviewService
{
    public function __construct(private TargetAchievementService $targets) {}

    private function load(array $f): array
    {
        $batches = DB::table('brm_batches')->where('tenant_id', $f['tenant'])->where('current', true)
            ->whereIn('branch_id', array_keys($f['branches']))->whereBetween('day', [$f['from'], $f['to']]);
        $coverage = [];
        foreach ((clone $batches)->get(['branch_id', 'day', 'metrics', 'dimensions']) as $b) {
            $dimensions = json_decode($b->dimensions, true);
            foreach (json_decode($b->metrics, true) as $metric) {
                $coverage[$b->day][$b->branch_id][$metric] = $dimensions[$metric] ?? [];
            }
        }
        $q = DB::table('brm_snapshots as s')->joinSub($batches, 'b', 's.batch_id', '=', 'b.id')
            ->when($f['dept_restricted'], fn ($q) => $q->whereIn('s.department', $f['departments']));
        foreach (['speciality', 'entity', 'patient_category', 'revenue_category'] as $key) {
            if (! empty($f[$key])) {
                $q->where('s.'.$key, $f[$key]);
            }
        }
        $keys = ['b.branch_id', 'b.day', 's.metric', 's.speciality', 's.entity', 's.revenue_category'];

        return [$coverage, $q->select($keys)->selectRaw('SUM(s.value) as total')->groupBy(...$keys)->get()];
    }

    private function values(array $dataset, array $f): array
    {
        [$coverage,$rows] = $dataset;
        $sums = [];
        foreach ($rows as $r) {
            if ($r->day < $f['from'] || $r->day > $f['to'] || ! isset($f['branches'][$r->branch_id])) {
                continue;
            }
            foreach (['speciality', 'entity', 'revenue_category'] as $k) {
                if (isset($f[$k]) && $f[$k] !== '' && $f[$k] !== $r->$k) {
                    continue 2;
                }
            }
            if ($r->metric === 'opening_outstanding' && $r->day !== $f['from']) {
                continue;
            }
            if ($r->metric === 'closing_outstanding' && $r->day !== $f['to']) {
                continue;
            }
            $sums[$r->metric] = ($sums[$r->metric] ?? 0) + (float) $r->total;
        }
        $values = [];
        $required = array_filter(['speciality', 'entity', 'patient_category', 'revenue_category'], fn ($k) => ! empty($f[$k]));
        if ($f['dept_restricted']) {
            $required[] = 'department';
        }
        foreach (ReviewMetrics::INPUTS as $metric) {
            $start = $metric === 'closing_outstanding' ? $f['to'] : $f['from'];
            $end = $metric === 'opening_outstanding' ? $f['from'] : $f['to'];
            $complete = (bool) $f['branches'] && (! $f['dept_restricted'] || (bool) $f['departments']);
            for ($d = CarbonImmutable::parse($start); $complete && $d->toDateString() <= $end; $d = $d->addDay()) {
                foreach (array_keys($f['branches']) as $id) {
                    $available = $coverage[$d->toDateString()][$id][$metric] ?? null;
                    if ($available === null || array_diff($required, $available)) {
                        $complete = false;
                        break;
                    }
                }
            }
            $values[$metric] = $complete ? round($sums[$metric] ?? 0, 4) : null;
        }

        return $values;
    }

    private function comparison(array $f): array
    {
        $a = CarbonImmutable::parse($f['from']);
        $b = CarbonImmutable::parse($f['to']);
        if (($f['comparison'] ?? '') === 'previous_period') {
            $days = (int) $a->diffInDays($b) + 1;

            return array_merge($f, ['from' => $a->subDays($days)->toDateString(), 'to' => $b->subDays($days)->toDateString()]);
        }

        return array_merge($f, ['from' => $a->subYearNoOverflow()->toDateString(), 'to' => $b->subYearNoOverflow()->toDateString()]);
    }

    public function report(string $section, array $f): array
    {
        return DB::transaction(function () use ($section, $f) {
            $previous = $this->comparison($f);
            $revisions = DB::table('brm_batches')->where('tenant_id', $f['tenant'])->where('current', true)
                ->whereIn('branch_id', array_keys($f['branches']))
                ->whereBetween('day', [$previous['from'], $f['to']])->orderBy('id')->pluck('id');
            $approved = $this->targets->history($f)->where('status', 'Approved')->get();
            $key = 'brm-report-v2:'.hash('sha256', json_encode([$section, $f, $revisions, $approved->pluck('id')]));

            return Cache::remember($key, 300, fn () => $this->calculate($section, $f, $previous, $approved));
        });
    }

    private function calculate(string $section, array $f, array $previous, $approved): array
    {
        $dataset = $this->load($f);
        $old = $this->load($previous);
        $targetMetric = $section === 'targets' ? ($f['target_metric'] ?? 'net_revenue') : 'net_revenue';
        $compute = function (array $scope, array $comparison, ?float $denominator) use ($dataset, $old, $approved, $section, $targetMetric) {
            $actual = $this->values($dataset, $scope);
            $prior = $this->values($old, $comparison);
            [$target,$prorata] = $this->targets->totals($scope, $targetMetric, $approved);
            [, $creditTarget] = $this->targets->totals($scope, 'credit_collections', $approved);
            $values = ReviewMetrics::derived($actual, (int) CarbonImmutable::parse($scope['from'])->diffInDays($scope['to']) + 1,
                $prior['net_revenue'], $target, $prorata, $creditTarget, $denominator);
            foreach (array_intersect(ReviewMetrics::SECTIONS[$section], ReviewMetrics::INPUTS) as $metric) {
                $values['previous_'.$metric] = $prior[$metric];
                $change = $actual[$metric] !== null && $prior[$metric] !== null ? $actual[$metric] - $prior[$metric] : null;
                $values[$metric.'_growth'] = ReviewMetrics::ratio($change, $prior[$metric], 100);
            }
            if ($section === 'targets') {
                $values['target'] = $target;
                $values['achievement'] = ReviewMetrics::ratio($actual[$targetMetric], $prorata, 100);
                $values['variance'] = $actual[$targetMetric] !== null && $prorata !== null ? round($actual[$targetMetric] - $prorata, 4) : null;
            }

            return $values;
        };
        $summary = $compute($f, $previous, null);
        $keys = $section === 'targets' ? [$targetMetric, 'target', 'prorata_target', 'achievement', 'variance'] : ReviewMetrics::SECTIONS[$section];
        $comparisonKeys = ['previous_net_revenue'];
        if (in_array($section, ['specialities', 'ip', 'op', 'er', 'branches', 'revenue'], true)) {
            foreach (array_intersect($keys, ReviewMetrics::INPUTS) as $metric) {
                $comparisonKeys[] = 'previous_'.$metric;
                $comparisonKeys[] = $metric.'_growth';
            }
        }
        $select = fn ($row) => array_intersect_key($row, array_flip([...$keys, ...$comparisonKeys]));
        $series = [];
        for ($month = CarbonImmutable::parse($f['from'])->startOfMonth(); $month->toDateString() <= $f['to']; $month = $month->addMonth()) {
            $slice = array_merge($f, ['from' => max($f['from'], $month->toDateString()), 'to' => min($f['to'], $month->endOfMonth()->toDateString())]);
            $comp = $this->comparison($slice);
            if (($f['comparison'] ?? '') === 'previous_period') {
                $offset = (int) CarbonImmutable::parse($previous['from'])->diffInDays($f['from']);
                foreach (['from', 'to'] as $k) {
                    $comp[$k] = CarbonImmutable::parse($slice[$k])->subDays($offset)->toDateString();
                }
            }
            $monthly = $compute($slice, $comp, null);
            $series[] = ['period' => $month->format('Y-m')] + $select($monthly);
        }
        $groups = [];
        $dims = match ($section) {
            'overview','revenue' => ['branch', 'entity', 'revenue_category'],'specialities' => ['speciality'],'branches' => ['branch', 'entity'],
            'ip','op','er' => ['branch', 'speciality'],default => []
        };
        foreach ($dims as $dim) {
            if ($dim === 'branch') {
                $branches = BranchPerformanceService::branches($f, $previous, function ($current, $prior) use ($compute, $select, $summary) {
                    $v = $compute($current, $prior, $summary['net_revenue']);

                    return $select($v) + ['contribution' => $v['contribution']];
                });
                array_push($groups, ...$branches);

                continue;
            }
            $labels = $dataset[1]->pluck($dim)->merge($old[1]->pluck($dim))->unique()->filter()->values()->all();
            foreach ($labels as $name) {
                $filter = [$dim => $name];
                $v = $compute(array_merge($f, $filter), array_merge($previous, $filter), $summary['net_revenue']);
                $groups[] = ['dimension' => $dim, 'name' => $name] + $select($v) + ['contribution' => $v['contribution']];
            }
        }
        usort($groups, fn ($a, $b) => ($b['net_revenue'] ?? -INF) <=> ($a['net_revenue'] ?? -INF));

        return ['metrics' => array_intersect_key($summary, array_flip($keys)), 'monthly' => $series, 'groups' => $groups,
            'rankings' => $section === 'specialities' ? SpecialityPerformanceService::rankings($groups) : null,
            'inputs' => array_intersect_key($summary, array_flip(ReviewMetrics::INPUTS)),
            'measures' => $summary, 'scope' => ['from' => $f['from'], 'to' => $f['to'], 'branches' => $f['branches'],
                'comparison_from' => $previous['from'], 'comparison_to' => $previous['to']], 'missing_label' => 'Pending source verification'];
    }
}
