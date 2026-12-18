<?php

namespace App\Console\Commands;

use App\Enums\Branch;
use App\Jobs\EmailBrmReportJob;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SendBrmReport extends Command
{
    protected $signature = 'brm:send-report
                            {branch : chromepet|oragadam|all}
                            {period : weekly|monthly}
                            {--from= : Override from date (Y-m-d)}
                            {--to=   : Override to date (Y-m-d)}
                            {--email=* : Limit delivery to these eligible recipients}';

    protected $description = 'Generate and email BRM (Business Revenue Management) reports — weekly or monthly';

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
        $period     = $this->argument('period');
        $branchArg  = $this->argument('branch');
        $overEmails = $this->option('email');

        [$from, $to] = $this->resolveDateRange($period);

        $branches = $branchArg === 'all' ? Branch::cases() : [Branch::from($branchArg)];

        $this->info("BRM {$period} report: {$from} → {$to}");

        foreach ($branches as $branchEnum) {
            if (!\App\Models\HospitalBranch::where("key", $branchEnum->value)->where("is_active", true)->exists()) {
                continue;
            }
            $this->info("  Branch: {$branchEnum->value}");

            $recipients = $this->recipientsFor($branchEnum);
            if ($overEmails) {
                $recipients = array_intersect($recipients, $overEmails);
            }

            if (empty($recipients)) {
                $this->warn("    No recipients for {$branchEnum->value}. Skipping.");
                continue;
            }

            foreach ($recipients as $email) {
                EmailBrmReportJob::dispatch(
                    $branchEnum->value, $from, $to, $period, $email, TenantContext::id()
                );
                $this->line('    Report queued.');
            }

            AuditLog::record("scheduled_brm_{$period}", [
                'recipient_count' => count($recipients),
                'from'       => $from,
                'to'         => $to,
            ], $branchEnum->value, $from);
        }

        $this->info('Done.');
        return Command::SUCCESS;
    }

    /**
     * Resolve from/to based on period or manual overrides.
     * weekly  → previous Monday to Sunday
     * monthly → 1st to last day of previous month
     */
    private function resolveDateRange(string $period): array
    {
        $fromOverride = $this->option('from');
        $toOverride   = $this->option('to');

        if ($fromOverride && $toOverride) {
            return [$fromOverride, $toOverride];
        }

        $today = Carbon::today();

        if ($period === 'monthly') {
            // Last day of the month schedule: report covers 1st to today
            // (run at month end, so "today" is the last day)
            $from = $today->copy()->startOfMonth()->toDateString();
            $to   = $today->toDateString();
            return [$from, $to];
        }

        // weekly: Monday schedule → covers last week Mon-Sun
        // If today is Monday, report previous Mon–Sun
        $lastMonday = $today->copy()->startOfWeek(Carbon::MONDAY)->subWeek();
        $lastSunday = $lastMonday->copy()->endOfWeek(Carbon::SUNDAY);
        return [
            $lastMonday->toDateString(),
            $lastSunday->toDateString(),
        ];
    }

    private function recipientsFor(Branch $branch): array
    {
        return User::query()
            ->forCurrentTenant()
            ->where('is_active', true)
            ->whereNull('locked_at')
            ->whereIn('role', ['admin', 'manager'])
            ->with('userBranches')->get()
            ->filter(fn (User $user) => $user->hasPermission('brm_report.view') && $user->hasGlobalBranchAccess() && $user->canAccessBranch($branch->value))
            ->pluck('email')
            ->toArray();
    }
}
