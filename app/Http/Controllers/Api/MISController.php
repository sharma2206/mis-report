<?php

namespace App\Http\Controllers\Api;

use App\Enums\Branch;
use App\Http\Controllers\Controller;
use App\Http\Requests\MISRequest;
use App\Http\Resources\ImportLogResource;
use App\Http\Requests\MISUploadRequest;
use App\Http\Requests\MISUploadSingleRequest;
use App\Models\AuditLog;
use App\Models\ImportLog;
use App\Models\MisReport;
use App\Repositories\CachedMisRepository;
use App\Services\CachedAnalyticsService;
use App\Services\CsvProcessingService;
use App\Services\MISService;
use App\Support\TenantContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Carbon\Carbon;

class MISController extends Controller
{
    public function admissionRange(Request $request, string $branch, \App\Services\ReportRangeImport $import): JsonResponse
    {
        return $this->reportRange($request, $branch, $import, 'admission');
    }

    public function surgeryRange(Request $request, string $branch, \App\Services\ReportRangeImport $import): JsonResponse
    {
        return $this->reportRange($request, $branch, $import, 'surgery');
    }

    public function billRange(Request $request, string $branch, \App\Services\ReportRangeImport $import): JsonResponse
    {
        return $this->reportRange($request, $branch, $import, 'bill_items');
    }

    public function cashierRange(Request $request, string $branch, \App\Services\ReportRangeImport $import): JsonResponse
    {
        return $this->reportRange($request, $branch, $import, 'cashier');
    }

    private function reportRange(Request $request, string $branch, \App\Services\ReportRangeImport $import, string $report): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'extensions:csv', 'mimes:csv,txt', 'max:' . config('imports.max_file_kilobytes')],
            'approval' => ['nullable', 'string', 'max:1000000', 'required_if:confirm,true'],
            'confirm' => ['sometimes', 'boolean'],
        ]);

        return response()->json($import->handle(
            $data['file'],
            $branch,
            $request->user()->id,
            $request->user()->name,
            $request->boolean('confirm') ? $data['approval'] : null,
            $report,
        ));
    }

    /**
     * @param MISService $misService
     * @param CsvProcessingService $csvService
     */
    public function __construct(
        private MISService $misService,
        private CsvProcessingService $csvService
    ) {}

    /**
     * Upload CSV files, import data, and generate MIS report.
     *
     * Chromepet: bill_file + cashier_file + package_file (3 files)
     * Oragadam:  bill_file + cashier_file               (2 files)
     *
     * @param MISUploadRequest $request
     * @param string $branch
     * @return JsonResponse
     */
    public function upload(MISUploadRequest $request, string $branch): JsonResponse
    {
        return $this->processImport($request, false);
    }

    /**
     * Upload a single report file.
     * POST /api/mis/{branch}/upload-single
     * Any one of the six file fields may be submitted; others are ignored.
     */
    public function uploadSingle(MISUploadSingleRequest $request, string $branch): JsonResponse
    {
        return $this->processImport($request, true);
    }

    private function processImport(MISUploadRequest|MISUploadSingleRequest $request, bool $single): JsonResponse
    {
        abort_unless(TenantContext::id(), 403);
        $branch = $request->branch();
        $date = $request->reportDate();
        $user = $request->user();

        $imported = $this->csvService->process(
            branch: $branch,
            date: $date,
            billFile: $request->file('bill_file'),
            cashierFile: $request->file('cashier_file'),
            packageFile: $request->file('package_file'),
            erFile: $request->file('er_file'),
            ipFile: $request->file('ip_file'),
            surgeryFile: $request->file('surgery_file'),
            userId: $user->id,
            uploadedBy: $user->name,
        );

        $logs = $imported['logs'];
        abort_if($logs === [], 422, 'The selected branch has no supported CSV files in this upload.');
        $sources = $imported['sources'];
        $reportType = $single ? array_key_first($logs) : null;
        $report = $this->misService->generateMIS($branch, $date, $sources);
        unset($imported['logs'], $imported['sources']);

        AuditLog::record($single ? 'upload_single' : 'upload', [
            'branch' => $branch->value,
            'date' => $date,
            'type' => $reportType,
            'imported' => $imported,
            'sources' => $sources,
            'queued' => false,
        ], $branch->value, $date);

        $failed = array_filter($logs, fn (array $log) => ! $log['success']);
        if ($failed) {
            return response()->json([
                'success' => false,
                'message' => 'Import failed for ' . implode(', ', array_keys($failed)) . '. Check the CSV headings and report date. See Import History for details.',
                'errors' => ['file' => array_column($failed, 'error_message')],
            ], 422);
        }

        return response()->json([
            'success' => true,
            'queued' => false,
            'message' => $single
                ? 'File imported successfully.'
                : 'Files processed and MIS report generated successfully.',
            'imported' => $imported,
            'logs' => $logs,
            'report_type' => $reportType,
            'data' => $report,
        ]);
    }

    /**
     * Return the latest import status for every report type for a branch.
     * GET /api/mis/{branch}/import-status
     */
    public function importStatus(string $branch): JsonResponse
    {
        $types = ['bill_items', 'cashier', 'er', 'ip', 'surgery', 'package'];
        $logs = ImportLog::where('branch', $branch);

        $result = [];
        foreach ($types as $type) {
            $log = (clone $logs)->whereNull('rolled_back_at')->where(fn ($query) => $query
                ->where('report_type', $type)->orWhereJsonContains('files_uploaded', $type))
                ->latest()->orderByDesc('id')->first();
            $result[$type] = $log ? $this->importStatusRow($log) : ['status' => 'pending'];
        }

        $froms = array_column($result, 'period_from');
        $tos = array_column($result, 'period_to');

        return response()->json([
            'success'      => true,
            'data'         => $result,
            'overall_from' => $froms ? min($froms) : null,
            'overall_to'   => $tos ? max($tos) : null,
        ]);
    }

    private function importStatusRow(ImportLog $log): array
    {
        return [
            'status'      => $log->status,
            'log_id'      => $log->id,
            'imported_at' => $log->created_at?->toIso8601String(),
            'rows'        => $log->rows_imported,
            'skipped'     => $log->rows_skipped,
            'errors'      => $log->rows_errored,
            'period_from' => $log->period_from?->toDateString(),
            'period_to'   => $log->period_to?->toDateString(),
            'report_date' => $log->report_date?->toDateString(),
            'uploaded_by' => $log->uploaded_by,
            'duration_ms' => $log->duration_ms,
        ];
    }

    /**
     * List import history logs.
     * GET /api/mis/import-logs?branch=chromepet&limit=20
     */
    public function importLogs(\Illuminate\Http\Request $request): JsonResponse
    {
        $branch = $request->input('branch');
        $limit  = min((int) $request->input('limit', 20), 100);

        $query = ImportLog::orderByDesc('created_at');
        if ($branch) $query->where('branch', $branch);
        if ($type = $request->input('type')) $query->where(function ($q) use ($type) {
            $q->where('report_type', $type)->orWhereJsonContains('files_uploaded', $type);
        });
        if ($status = $request->input('status')) $query->where('status', $status);
        if ($from = $request->input('from')) $query->whereDate('report_date', '>=', $from);
        if ($to = $request->input('to')) $query->whereDate('report_date', '<=', $to);
        if ($user = trim((string) $request->input('user', ''))) $query->where('uploaded_by', 'like', "%{$user}%");
        if ($search = trim((string) $request->input('search', ''))) $query->where(function ($q) use ($search) {
            $q->where('branch', 'like', "%{$search}%")
                ->orWhere('report_type', 'like', "%{$search}%")
                ->orWhere('uploaded_by', 'like', "%{$search}%")
                ->orWhere('notes', 'like', "%{$search}%");
        });

        $logs = $query->paginate($limit)->withQueryString();

        return response()->json([
            'success' => true,
            'data'    => ImportLogResource::collection($logs->items()),
            'meta'    => [
                'total'        => $logs->total(),
                'per_page'     => $logs->perPage(),
                'current_page' => $logs->currentPage(),
                'last_page'    => $logs->lastPage(),
            ],
        ]);
    }

    /**
     * Rollback an import: delete all rows imported in that batch, mark log as rolled back.
     * DELETE /api/mis/import-logs/{id}
     */
    public function rollbackImport(\Illuminate\Http\Request $request, int $id): JsonResponse
    {
        $log = ImportLog::findOrFail($id);

        // Prevent double-rollback
        if ($log->rolled_back_at) {
            return response()->json(['success' => false, 'message' => 'This import has already been rolled back.'], 422);
        }

        // Rollback URL has no {branch} segment — middleware cannot cover it; check explicitly
        if (! $request->user()->canAccessBranch($log->branch)) {
            return response()->json(['success' => false, 'message' => 'Access denied for this branch.'], 403);
        }

        if ($log->status === 'processing') {
            return response()->json(['success' => false, 'message' => 'Wait for this import to finish before rolling it back.'], 409);
        }

        $branchEnum = Branch::from($log->branch);
        $date       = $log->report_date->toDateString();

        $deleted = $this->csvService->deleteSourceForBranchDate(
            $branchEnum,
            $date,
            $log->report_type
        );

        // Remove the materialized MIS snapshot so the dashboard does not
        // serve aggregated figures from data that no longer exists
        MisReport::where('branch', $log->branch)
            ->whereDate('report_date', $date)
            ->delete();

        CachedMisRepository::bustFor($log->branch, $date);
        CachedAnalyticsService::bustForBranch($log->branch);

        // Mark log
        $log->update([
            'rolled_back_at' => now(),
            'rolled_back_by' => $request->user()?->name ?? 'system',
            'status'         => 'rolled_back',
        ]);

        AuditLog::record('import_rollback', [
            'import_log_id' => $id,
            'branch'        => $log->branch,
            'date'          => $date,
            'source'        => $log->report_type,
            'rows_deleted'  => $deleted,
        ], $log->branch, $date, $request);

        return response()->json([
            'success' => true,
            'message' => "Rolled back {$deleted} {$log->report_type} rows for {$log->branch} on {$date}.",
        ]);
    }

    /**
     * Display the MIS report.
     *
     * @param MISRequest $request
     * @param string $branch
     * @param string $date
     * @return JsonResponse
     */
    public function show(MISRequest $request, string $branch, string $date): JsonResponse
    {
        $request->merge(['branch' => $branch, 'date' => $date]);

        $data = $this->misService->generateMIS($request->branch(), $request->reportDate());

        AuditLog::record('report_viewed', ['branch' => $branch, 'date' => $date], $branch, $date, $request);

        return response()->json([
            'success' => true,
            'data'    => $data,
        ]);
    }

    /**
     * Export the MIS report to Excel.
     *
     * @param MISRequest $request
     * @param string $branch
     * @param string $date
     * @return BinaryFileResponse|JsonResponse
     */
    public function export(MISRequest $request, string $branch, string $date)
    {
        $request->merge(['branch' => $branch, 'date' => $date]);

        $data = $this->misService->generateMIS($request->branch(), $request->reportDate());

        $filename = $this->formatReportFilename($request->branch(), $request->reportDate());

        AuditLog::record('export_excel', ['branch' => $branch, 'date' => $date], $branch, $date, $request);

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\MISExport($data),
            "{$filename}.xlsx"
        );
    }

    /**
     * Export the MIS report to PDF.
     *
     * @param MISRequest $request
     * @param string $branch
     * @param string $date
     * @return \Illuminate\Http\Response|JsonResponse
     */
    public function exportPdf(MISRequest $request, string $branch, string $date)
    {
        $request->merge(['branch' => $branch, 'date' => $date]);

        $data = $this->misService->generateMIS($request->branch(), $request->reportDate());

        $pdf = Pdf::loadView('exports.mis_pdf', ['data' => $data])
            ->setPaper('a4', 'landscape');

        $filename = $this->formatReportFilename($request->branch(), $request->reportDate());

        AuditLog::record('export_pdf', ['branch' => $branch, 'date' => $date], $branch, $date, $request);

        return $pdf->download("{$filename}.pdf");
    }

    /**
     * Export MIS report as CSV (flat tabular rows).
     */
    public function exportCsv(MISRequest $request, string $branch, string $date)
    {
        $request->merge(['branch' => $branch, 'date' => $date]);
        $data     = $this->misService->generateMIS($request->branch(), $request->reportDate());
        $filename = $this->formatReportFilename($request->branch(), $request->reportDate(), 'MIS');
        AuditLog::record('export_csv', ['branch' => $branch, 'date' => $date], $branch, $date, $request);
        return \Maatwebsite\Excel\Facades\Excel::download(new \App\Exports\MisCsvExport($data), "{$filename}.csv", \Maatwebsite\Excel\Excel::CSV);
    }

    /**
     * Queue an email of the PDF report to a given address.
     * POST /api/mis/{branch}/{date}/email   body: { "to": "email@example.com" }
     */
    public function emailReport(MISRequest $request, string $branch, string $date): JsonResponse
    {
        $request->validate(['to' => 'required|email']);
        $request->merge(['branch' => $branch, 'date' => $date]);
        $data = $this->misService->generateMIS($request->branch(), $request->reportDate());

        \App\Jobs\EmailReportJob::dispatch($data, $request->input('to'), $branch, $date, TenantContext::id());
        AuditLog::record('email_queued', ['to' => $request->input('to'), 'branch' => $branch, 'date' => $date], $branch, $date, $request);

        return response()->json(['success' => true, 'message' => 'Report email queued successfully.']);
    }

    /**
     * Get dashboard summary for all branches on a given date.
     *
     * @param string $date
     * @return JsonResponse
     */
    public function dashboard(string $date): JsonResponse
    {
        $summary = $this->misService->getDashboardSummary($date);

        return response()->json([
            'success' => true,
            'data'    => $summary,
        ]);
    }

    /**
     * Print-preview page (browser prints / saves to PDF).
     * GET /print/{branch}/{date}
     */
    public function printPreview(string $branch, string $date)
    {
        $user = auth()->user();
        if (! $user) {
            abort(401, 'Authentication required.');
        }
        if (! $user->canAccessBranch($branch)) {
            abort(403, 'Access denied for this branch.');
        }

        $tenantId = $user->tenant_id ?: \App\Support\TenantContext::defaultId();
        if ($tenantId) {
            \App\Support\TenantContext::set((int) $tenantId);
        }

        try {
            $branchEnum = \App\Enums\Branch::from($branch);
            $data       = $this->misService->generateMIS($branchEnum, $date);
            return view('print_preview', compact('data', 'branch', 'date'));
        } finally {
            \App\Support\TenantContext::forget();
        }
    }

    /**
     * Export doctor-wise BRM (Business Revenue Management) report as multi-sheet Excel.
     * Sheets: ER IP | OP SERVICES | OP CONSULTATIONS
     * Query params: from=Y-m-d&to=Y-m-d&report=ibr (Chromepet only)
     */
    public function exportBrm(Request $request, string $branch)
    {
        $branchEnum = \App\Enums\Branch::from($branch);
        $report = $request->validate(['report' => 'sometimes|in:ibr'])['report'] ?? null;
        abort_if($report === 'ibr' && $branchEnum !== Branch::CHROMEPET, 422, 'The IBR export requires the Chromepet branch.');
        $ibr = $branchEnum === Branch::CHROMEPET ? $report === 'ibr' : null;

        $from = $request->query('from') ?: Carbon::today()->toDateString();
        $to   = $request->query('to')   ?: $from;

        $fromDt = Carbon::createFromFormat('Y-m-d', $from);
        $toDt   = Carbon::createFromFormat('Y-m-d', $to);

        $branchShort = $ibr ? 'IBR' : strtoupper(substr($branch, 0, 3));
        $filename    = "BRM-{$branchShort}-{$fromDt->format('dMY')}-{$toDt->format('dMY')}";

        AuditLog::record('export_brm', [
            'branch' => $branch,
            'report' => $ibr ? 'ibr' : $branch,
            'from' => $from,
            'to' => $to,
        ], $branch, $from, $request);

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\BRMExport($branchEnum->value, $from, $to, $ibr),
            "{$filename}.xlsx"
        );
    }

    private function formatReportFilename(\App\Enums\Branch $branchEnum, string $date, string $prefix = 'Sales VS Collection'): string
    {
        $dt = Carbon::createFromFormat('Y-m-d', $date);
        $formattedDate = $dt->format('jS F Y');

        return "{$prefix} {$formattedDate}({$branchEnum->label()})";
    }
}
