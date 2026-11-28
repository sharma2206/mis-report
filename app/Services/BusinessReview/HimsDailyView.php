<?php

namespace App\Services\BusinessReview;

use App\Contracts\HimsSourceAdapter;
use App\Support\TenantContext;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

final class HimsDailyView implements HimsSourceAdapter
{
    public function key(): string
    {
        return 'business_review_daily';
    }

    public function capabilities(): array
    {
        return ReviewMetrics::INPUTS;
    }

    public function health(): array
    {
        return ['configured' => (bool) config('business_review.daily_view')];
    }

    public function fetch(string $branch, DateTimeInterface $from, DateTimeInterface $to): iterable
    {
        $view = config('business_review.daily_view');
        if (! $view || ! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $view) || ! TenantContext::id()) {
            throw new LogicException('An approved mapped view and tenant context are required.');
        }

        return DB::connection('hims')->table($view)->where('tenant_id', TenantContext::id())
            ->where('branch', $branch)->whereBetween('day', [$from->format('Y-m-d'), $to->format('Y-m-d')])
            ->select(['tenant_id', 'branch', 'day', 'metric', 'value', 'source_record', 'entity', 'speciality', 'department', 'patient_category', 'revenue_category'])->cursor();
    }
}
