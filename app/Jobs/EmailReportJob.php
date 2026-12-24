<?php

namespace App\Jobs;

use App\Mail\ReportMail;
use App\Models\AuditLog;
use App\Services\ReportDeliveryAccess;
use App\Support\TenantContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class EmailReportJob implements ShouldQueue, \Illuminate\Contracts\Queue\ShouldBeEncrypted
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 120;

    public function __construct(
        private readonly array  $reportData,
        private readonly string $to,
        private readonly string $branch,
        private readonly string $date,
        private readonly ?int $tenantId = null,
        private readonly ?int $requesterId = null,
    ) {}

    public function handle(): void
    {
        if (!isset($this->tenantId) || !\App\Models\Tenant::whereKey($this->tenantId)->where('is_active', true)->exists()) {
            throw new \RuntimeException('Report requires an active tenant.');
        }
        $previous = TenantContext::id();
        TenantContext::set($this->tenantId);
        try {
            $permission = $this->requesterId === null ? 'mis_report.view' : 'mis_report.email';
            ReportDeliveryAccess::authorize($this->branch, $this->to, $permission, $this->requesterId);
            $this->send();
        } finally {
            $previous === null ? TenantContext::forget() : TenantContext::set($previous);
        }
    }

    private function send(): void
    {
        $pdf = Pdf::loadView('exports.mis_pdf', ['data' => $this->reportData])->setPaper('a4', 'landscape');
        $tmpPath = tempnam(sys_get_temp_dir(), 'mis_');
        if ($tmpPath === false) {
            throw new \RuntimeException('Unable to create a temporary MIS attachment.');
        }

        try {
            if (file_put_contents($tmpPath, $pdf->output()) === false) {
                throw new \RuntimeException('Unable to write the temporary MIS attachment.');
            }

            Mail::to($this->to)->send(new ReportMail(
                reportData: $this->reportData,
                branch: $this->branch,
                date: $this->date,
                pdfPath: $tmpPath,
            ));
        } finally {
            unlink($tmpPath);
        }

        $this->record('email_sent');
    }

    public function failed(\Throwable $e): void
    {
        $this->record('email_failed', ['error_type' => $e::class]);
    }

    private function record(string $event, array $details = []): void
    {
        $previous = TenantContext::id();
        if (isset($this->tenantId)) {
            TenantContext::set($this->tenantId);
        }

        try {
            AuditLog::record($event, $details + [
                'to' => $this->to,
                'branch' => $this->branch,
                'date' => $this->date,
            ], $this->branch, $this->date);
        } finally {
            $previous === null ? TenantContext::forget() : TenantContext::set($previous);
        }
    }
}
