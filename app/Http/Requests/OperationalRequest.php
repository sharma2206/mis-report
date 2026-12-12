<?php

namespace App\Http\Requests;

use App\Enums\Branch;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OperationalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'branch' => ['required', 'string', Rule::enum(Branch::class)],
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'to' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:from'],
            'department' => ['nullable', 'string', 'max:255'],
            'departments' => ['nullable', 'array', 'max:100'],
            'departments.*' => ['string', 'max:255'],
        ];
    }

    public function branch(): string
    {
        return $this->validated('branch');
    }

    public function reportDate(): string
    {
        return $this->validated('date') ?? $this->validated('to') ?? now()->toDateString();
    }

    public function from(): string
    {
        return $this->validated('from') ?? Carbon::parse($this->to())->startOfMonth()->toDateString();
    }

    public function to(): string
    {
        return $this->validated('to') ?? $this->reportDate();
    }

    public function departments(): ?array
    {
        $requested = $this->validated('department') ?? $this->validated('departments');
        if ($requested !== null && $requested !== '' && $requested !== []) {
            return array_values(array_filter(array_map('trim', is_array($requested) ? $requested : explode(',', $requested))));
        }

        return $this->user()->hasGlobalBranchAccess() ? null : $this->attributes->get('allowed_departments', []);
    }
}
