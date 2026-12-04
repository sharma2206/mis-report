<?php

namespace App\Http\Requests;

use App\Services\BusinessReview\TargetAchievementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BusinessReviewRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // An explicit date range takes precedence, including on target-management requests.
        if ($this->has('from') || $this->has('to')) {
            return;
        }
        $month = $this->query('month');
        $year = $this->query('financial_year');
        if (is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month)) {
            $start = CarbonImmutable::parse($month.'-01');
            $this->merge(['from' => $start->toDateString(), 'to' => $start->endOfMonth()->toDateString()]);
        } elseif (is_string($year) && preg_match('/^\d{4}$/D', $year)) {
            $this->merge(['from' => $year.'-04-01', 'to' => ((int) $year + 1).'-03-31']);
        }
    }

    public function rules(): array
    {
        return [
            'from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'comparison' => 'nullable|in:previous_year,previous_period',
            'target_metric' => ['nullable', Rule::in(TargetAchievementService::METRICS)],
            'branch' => 'nullable|string|max:100', 'department' => 'nullable|string|max:80',
            'speciality' => 'nullable|string|max:100', 'patient_category' => 'nullable|in:OP,IP,ER',
            'revenue_category' => 'nullable|string|max:100', 'entity' => 'nullable|string|max:100',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ];
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', 50);
    }

    public function scope(): array
    {
        abort_if(DB::getDefaultConnection() === 'hims', 503, 'Configure a local reporting database.');
        $f = $this->validated();
        $start = CarbonImmutable::parse($f['from']);
        $end = CarbonImmutable::parse($f['to']);
        abort_if($start->diffInDays($end) > 731, 422, 'Choose a reporting period of up to two years.');
        $branches = DB::table('branches')->where('tenant_id', $this->user()->tenant_id)
            ->where('is_active', true)->whereIn('key', $this->attributes->get('allowed_branches', []))
            ->when($f['branch'] ?? null, fn ($q, $v) => $q->where('key', $v))->pluck('name', 'id')->all();
        $assigned = $this->attributes->get('allowed_departments', []);
        $departments = ! empty($f['department']) ? [$f['department']] : $assigned;

        return $f + ['tenant' => $this->user()->tenant_id, 'branches' => $branches,
            'departments' => $departments, 'dept_restricted' => $departments !== [] || ! $this->user()->hasGlobalBranchAccess()];
    }
}
