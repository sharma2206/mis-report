<?php

namespace App\Console\Commands;

use App\Enums\Branch;
use App\Jobs\EmailReportJob;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MISService;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendMisReport extends Command
{
    protected $signature = 'mis:send-report
                            {branch : chromepet|oragadam|all}
                            {period : daily|weekly|monthly}
                            {--date= : Override date (Y-m-d), defaults to yesterday}
                            {--email=* : Limit delivery to these eligible recipients}';

    protected $description = 'Generate and email MIS reports on a schedule';

    public function __construct(private MISService $misService) { parent::__construct(); }

    public function handle(): int
    {
        $ids = Tenant::query()->where('is_active', true)->pluck('id');

        if ($ids->isEmpty()) {
            $this->error('No active tenant available.');
            return Command::FAILURE;
        }

        if ($ids->count() > 1 && $this->option('email')) {
            $this->error('Recipient overrides require a single active tenant.');
            return Command::FAILURE;
        }

        foreach ($ids as $id) {
            TenantContext::set((int) $id);
            try {
                $code = $this->dispatchReports();
                if ($code !== Command::SUCCESS) {
                    return $code;
                }
            } finally {
                TenantContext::forget();
            }
        }

        return Command::SUCCESS;
    }

    private function dispatchReports(): int
    {
        $period    = $this->argument('period');
        $branchArg = $this->argument('branch');
        $date      = $this->option('date') ?: Carbon::yesterday()->toDateString();
        $overrideEmails = $this->option('email');

        $branches = $branchArg === 'all' ? Branch::cases() : [Branch::from($branchArg)];

        foreach ($branches as $branchEnum) {
            if (!\App\Models\HospitalBranch::where("key", $branchEnum->value)->where("is_active", true)->exists()) {
                continue;
            }
            $this->info("Generating {$period} report for {$branchEnum->value} on {$date}…");

            try {
                $data = $this->misService->generateMIS($branchEnum, $date);

                $recipients = $this->recipientsFor($branchEnum);
                if ($overrideEmails) {
                    $recipients = array_intersect($recipients, $overrideEmails);
                }

                if (empty($recipients)) {
                    $this->warn("  No recipients configured for {$branchEnum->value}. Skipping.");
                    continue;
                }

                foreach ($recipients as $email) {
                    EmailReportJob::dispatch($data, $email, $branchEnum->value, $date, TenantContext::id());
                    $this->line('    Report queued.');
                }

                AuditLog::record("scheduled_{$period}_report", [
                    'recipient_count' => count($recipients),
                    'date'       => $date,
                ], $branchEnum->value, $date);

            } catch (\Throwable $e) {
                $this->error('Report generation failed. See the audit log.');
                AuditLog::record("scheduled_report_failed", ['error_type' => $e::class], $branchEnum->value, $date);
                return Command::FAILURE;
            }
        }

        $this->info('Done.');
        return Command::SUCCESS;
    }

    private function recipientsFor(Branch $branch): array
    {
        return User::query()
            ->forCurrentTenant()
            ->where('is_active', true)
            ->whereNull('locked_at')
            ->whereIn('role', ['admin', 'manager'])
            ->with('userBranches')->get()
            ->filter(fn (User $user) => $user->hasPermission('mis_report.view') && $user->hasGlobalBranchAccess() && $user->canAccessBranch($branch->value))
            ->pluck('email')
            ->toArray();
    }
}
