<?php

namespace App\Jobs;

use App\Enums\Branch;
use App\Exports\BRMExport;
use App\Support\TenantContext;
use App\Mail\BrmReportMail;
use App\Models\AuditLog;
use App\Services\ReportDeliveryAccess;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;

class EmailBrmReportJob implements ShouldQueue, \Illuminate\Contracts\Queue\ShouldBeEncrypted
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 180;

    public function __construct(
        private readonly string $branch,
        private readonly string $from,
        private readonly string $to,
        private readonly string $period,
        private readonly string $toEmail,
        private readonly ?int $tenantId = null,
    ) {}

    public function handle(): void
    {
        if (!isset($this->tenantId) || !\App\Models\Tenant::whereKey($this->tenantId)->where('is_active', true)->exists()) {
            throw new \RuntimeException('Report requires an active tenant.');
        }
        $previous = TenantContext::id();
        TenantContext::set($this->tenantId);

        try {
            ReportDeliveryAccess::authorize($this->branch, $this->toEmail, 'brm_report.view');
            $this->send();
        } finally {
            $previous === null ? TenantContext::forget() : TenantContext::set($previous);
        }
    }

    private function send(): void
    {
        $branchShort = strtoupper(substr($this->branch, 0, 3));
        $fromFmt     = \Carbon\Carbon::parse($this->from)->format('dMY');
        $toFmt       = \Carbon\Carbon::parse($this->to)->format('dMY');
        $filename    = "BRM-{$branchShort}-{$fromFmt}-{$toFmt}.xlsx";
        $ibr = $this->branch === Branch::CHROMEPET->value ? false : null;

        // Generate Excel bytes in memory
        $xlsxBytes = Excel::raw(
            new BRMExport($this->branch, $this->from, $this->to, $ibr),
            \Maatwebsite\Excel\Excel::XLSX
        );

        // Write to temp file for mail attachment
        $tmpPath = tempnam(sys_get_temp_dir(), 'brm_');
        if ($tmpPath === false) {
            throw new \RuntimeException('Unable to create a temporary BRM attachment.');
        }

        try {
            if (file_put_contents($tmpPath, $xlsxBytes) === false) {
                throw new \RuntimeException('Unable to write the temporary BRM attachment.');
            }

            Mail::to($this->toEmail)->send(new BrmReportMail(
                branch: $this->branch,
                from: $this->from,
                to: $this->to,
                period: $this->period,
                xlsxPath: $tmpPath,
                filename: $filename,
            ));
        } finally {
            unlink($tmpPath);
        }

        AuditLog::record("brm_email_sent", [
            'period' => $this->period,
            'to'     => $this->toEmail,
            'from'   => $this->from,
            'to_date'=> $this->to,
        ], $this->branch, $this->from);
    }

    public function failed(\Throwable $e): void
    {
        $previous = TenantContext::id();
        if (!isset($this->tenantId)) {
            return;
        }
        TenantContext::set($this->tenantId);

        try {
            AuditLog::record('brm_email_failed', [
                'to'    => $this->toEmail,
                'error_type' => $e::class,
            ], $this->branch, $this->from);
        } finally {
            $previous === null ? TenantContext::forget() : TenantContext::set($previous);
        }
    }
}
