<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\BusinessReview\HimsDailyView;
use App\Services\BusinessReview\ReviewMetrics;
use App\Services\BusinessReview\VerifiedLocalExtract;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class LoadBusinessReviewBatch extends Command
{
    protected $signature = 'brm:load-day {tenant} {branch} {day} {revision} {verifier} {--extract= : Approved JSON array of reporting entries} {--local-contract= : Approved scope and rules for imported local facts}';

    protected $description = 'Publish one verified daily branch snapshot from an approved extract or SELECT-only HIMS view';

    public function handle(HimsDailyView $adapter, VerifiedLocalExtract $local): int
    {
        if (DB::getDefaultConnection() === 'hims') {
            throw new \LogicException('Select the local reporting database.');
        }
        $tenant = $this->argument('tenant');
        $key = $this->argument('branch');
        $day = $this->argument('day');
        Validator::make($this->arguments(), ['day' => 'required|date_format:Y-m-d', 'revision' => 'required|string|max:100'])->validate();
        $branch = DB::table('branches')->where('tenant_id', $tenant)->where('key', $key)->where('is_active', true)->firstOrFail();
        $verifier = User::where('tenant_id', $tenant)->findOrFail($this->argument('verifier'));
        if (! $verifier->hasPermission('brm_report.verify') || ! $verifier->canAccessBranch($key)) {
            $this->error('A source verifier with access to this branch is required.');

            return self::FAILURE;
        }
        TenantContext::set((int) $tenant);
        try {
            $date = CarbonImmutable::parse($day);
            $readJson = fn ($file) => json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            if ($this->option('extract') && $this->option('local-contract')) {
                throw new \DomainException('Choose one input.');
            }
            $contract = $this->option('local-contract') ? $readJson($this->option('local-contract')) : null;
            $rows = match (true) {
                $contract !== null => $local->entries((int) $tenant, $key, $day, $contract),
                (bool) $this->option('extract') => $readJson($this->option('extract')),
                default => $adapter->fetch($key, $date, $date),
            };
            $provenance = match (true) {
                $contract !== null => ['input' => 'approved local imports', 'contract' => $contract],
                (bool) $this->option('extract') => ['input' => 'approved extract', 'sha256' => hash_file('sha256', $this->option('extract'))],
                default => ['input' => 'read-only HIMS view', 'view' => config('business_review.daily_view')],
            };
            DB::transaction(function () use ($rows, $branch, $tenant, $day, $verifier, $provenance) {
                DB::table('branches')->where('id', $branch->id)->lockForUpdate()->first();
                $identity = ['tenant_id' => $tenant, 'branch_id' => $branch->id, 'day' => $day, 'source' => 'approved_daily'];
                if (DB::table('brm_batches')->where($identity)->where('revision', $this->argument('revision'))->exists()) {
                    throw new \DomainException('This revision already exists. Supply a new revision for corrected data.');
                }
                DB::table('brm_batches')->where($identity)->update(['current' => false]);
                $batch = DB::table('brm_batches')->insertGetId($identity + ['revision' => $this->argument('revision'), 'verified_by' => $verifier->id, 'provenance' => json_encode($provenance), 'metrics' => '[]', 'dimensions' => '{}', 'created_at' => now(), 'updated_at' => now()]);
                $metrics = [];
                $dimensions = [];
                $mappings = [];
                foreach (['entity' => ['brm_entity_mappings', 'source_entity', 'reporting_entity'], 'speciality' => ['brm_speciality_mappings', 'source_speciality', 'reporting_speciality']] as $dim => [$table,$source,$label]) {
                    $active = DB::table($table)->where('tenant_id', $tenant)->where('branch_id', $branch->id)
                        ->where('effective_from', '<=', $day)->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $day))->get([$source, $label]);
                    foreach ($active as $map) {
                        if (isset($mappings[$dim][$map->$source])) {
                            throw new \DomainException('Overlapping reporting mappings for '.$dim);
                        }
                        $mappings[$dim][$map->$source] = $map->$label;
                    }
                }
                $buffer = [];
                foreach ($rows as $entry) {
                    $entry = (array) $entry;
                    if ((string) ($entry['tenant_id'] ?? '') !== (string) $tenant || ($entry['branch'] ?? null) !== $branch->key) {
                        throw new \DomainException('Extract rows must identify the selected tenant and branch.');
                    }
                    $rules = ['day' => ['required', Rule::in([$day])], 'metric' => ['required', Rule::in(ReviewMetrics::INPUTS)],
                        'source_record' => 'required|string|max:160', 'value' => 'required|numeric|decimal:0,4'];
                    foreach (['entity', 'department', 'speciality', 'patient_category', 'revenue_category'] as $k) {
                        $rules[$k] = 'present|nullable|string|max:100';
                    }
                    $data = Validator::make($entry, $rules)->validate();
                    unset($data['day']);
                    foreach (['entity', 'department', 'speciality', 'patient_category', 'revenue_category'] as $k) {
                        $data[$k] ??= '';
                    }
                    $fields = ['entity', 'department', 'speciality', 'patient_category', 'revenue_category'];
                    $supported = array_values(array_filter($fields, fn ($k) => $data[$k] !== ''));
                    $dimensions[$data['metric']] = array_values(array_intersect($dimensions[$data['metric']] ?? $fields, $supported));
                    foreach (['entity', 'speciality'] as $dim) {
                        $data[$dim] = $mappings[$dim][$data[$dim]] ?? 'Unmapped';
                    }
                    $buffer[] = $data + ['batch_id' => $batch];
                    if (count($buffer) >= 500) {
                        DB::table('brm_snapshots')->insert($buffer);
                        $buffer = [];
                    }
                    $metrics[$data['metric']] = true;
                }
                if (! $metrics) {
                    throw new \DomainException('An empty extract cannot certify a zero day.');
                }
                if ($buffer) {
                    DB::table('brm_snapshots')->insert($buffer);
                }
                DB::table('brm_batches')->where('id', $batch)->update(['metrics' => json_encode(array_keys($metrics)), 'dimensions' => json_encode($dimensions)]);
            });
        } finally {
            TenantContext::forget();
        }
        $this->info('Verified batch published.');

        return self::SUCCESS;
    }
}
