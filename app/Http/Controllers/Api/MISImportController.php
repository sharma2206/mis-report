<?php

namespace App\Http\Controllers\Api;

use App\Enums\Branch;
use App\Http\Controllers\Controller;
use App\Http\Requests\MISUploadRequest;
use App\Http\Requests\MISUploadSingleRequest;
use App\Http\Resources\ImportLogResource;
use App\Models\AuditLog;
use App\Models\ImportLog;
use App\Models\PatientRegistration;
use App\Services\BillItemCsvImport;
use App\Services\CsvProcessingService;
use App\Services\ImportRollbackService;
use App\Services\MISService;
use App\Services\ReportRangeImport;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MISImportController extends Controller
{
    public function __construct(
        private MISService $misService,
        private CsvProcessingService $csvService,
    ) {}

    public function admissionRange(Request $request, string $branch, ReportRangeImport $import): JsonResponse
    {
        return $this->reportRange($request, $branch, $import, 'admission');
    }

    public function surgeryRange(Request $request, string $branch, ReportRangeImport $import): JsonResponse
    {
        return $this->reportRange($request, $branch, $import, 'surgery');
    }

    public function billRange(Request $request, string $branch, ReportRangeImport $import): JsonResponse
    {
        return $this->reportRange($request, $branch, $import, 'bill_items');
    }

    public function cashierRange(Request $request, string $branch, ReportRangeImport $import): JsonResponse
    {
        return $this->reportRange($request, $branch, $import, 'cashier');
    }

    public function packageRange(Request $request, string $branch, ReportRangeImport $import): JsonResponse
    {
        return $this->reportRange($request, $branch, $import, 'package');
    }

    public function labRange(Request $request, string $branch, ReportRangeImport $import): JsonResponse
    {
        return $this->reportRange($request, $branch, $import, 'lab');
    }

    public function radiologyRange(Request $request, string $branch, ReportRangeImport $import): JsonResponse
    {
        return $this->reportRange($request, $branch, $import, 'radiology');
    }

    public function registrationRange(Request $request, string $branch, ReportRangeImport $import): JsonResponse
    {
        return $this->reportRange($request, $branch, $import, 'registration');
    }

    private function reportRange(Request $request, string $branch, ReportRangeImport $import, string $report): JsonResponse
    {
        $fileLimit = config($report === 'bill_items' ? 'imports.max_bill_file_kilobytes' : 'imports.max_individual_file_kilobytes');
        $data = $request->validate([
            'file' => ['required', 'file', 'extensions:csv', 'mimes:csv,txt', 'max:'.$fileLimit],
            'approval' => ['nullable', 'string', 'max:1000000', 'required_if:confirm,true'],
            'confirm' => ['sometimes', 'boolean'],
        ]);

        if ($report === 'bill_items') {
            $selectedBranch = Branch::tryFrom($branch);
            abort_unless($selectedBranch, 422, 'Select a supported branch for report imports.');

            return response()->json(app(BillItemCsvImport::class)->handle(
                $data['file'], $selectedBranch, $request->user()->id, $request->user()->name,
                $request->boolean('confirm') ? $data['approval'] : null,
            ));
        }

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
     * Upload CSV files, import data, and generate MIS report.
     *
     * Chromepet: bill_file + cashier_file + package_file (3 files)
     * Oragadam:  bill_file + cashier_file               (2 files)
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
                'message' => 'Import failed for '.implode(', ', array_keys($failed)).'. Check the CSV headings and report date. See Import History for details.',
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
        $types = ['bill_items', 'cashier', 'er', 'ip', 'surgery', 'package', 'lab', 'radiology', 'registration'];
        $logs = ImportLog::where('branch', $branch);

        $result = [];
        foreach ($types as $type) {
            $log = (clone $logs)->whereNull('rolled_back_at')->where(fn ($query) => $query
                ->where('report_type', $type)->orWhereJsonContains('files_uploaded', $type))
                ->latest()->orderByDesc('id')->first();
            $result[$type] = $log ? $this->importStatusRow($log) : ['status' => 'pending'];
        }

        // Registration range imports cover many dates. Report the current branch's
        // unique registrations and actual coverage alongside latest import metadata.
        if ($result['registration']['status'] === 'success') {
            $latest = PatientRegistration::query()->where('branch', $branch)
                ->groupBy('uhid')->selectRaw('MAX(id)');
            $coverage = PatientRegistration::query()->whereIn('id', $latest)
                ->selectRaw('COUNT(*) AS total, MIN(registration_date) AS period_from, MAX(registration_date) AS period_to')
                ->first();
            $result['registration']['rows'] = (int) $coverage->total;
            $result['registration']['period_from'] = $coverage->period_from;
            $result['registration']['period_to'] = $coverage->period_to;
        }

        $froms = array_column($result, 'period_from');
        $tos = array_column($result, 'period_to');

        return response()->json([
            'success' => true,
            'data' => $result,
            'overall_from' => $froms ? min($froms) : null,
            'overall_to' => $tos ? max($tos) : null,
        ]);
    }

    private function importStatusRow(ImportLog $log): array
    {
        return [
            'status' => $log->status,
            'log_id' => $log->id,
            'imported_at' => $log->created_at?->toIso8601String(),
            'rows' => $log->rows_imported,
            'skipped' => $log->rows_skipped,
            'errors' => $log->rows_errored,
            'period_from' => $log->period_from?->toDateString(),
            'period_to' => $log->period_to?->toDateString(),
            'report_date' => $log->report_date?->toDateString(),
            'uploaded_by' => $log->uploaded_by,
            'duration_ms' => $log->duration_ms,
        ];
    }

    /**
     * List import history logs.
     * GET /api/mis/import-logs?branch=chromepet&limit=20
     */
    public function importLogs(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch' => ['nullable', 'string'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'type' => ['nullable', 'string', 'max:32'],
            'status' => ['nullable', 'string', 'max:16'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'user' => ['nullable', 'string', 'max:255'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);
        $query = ImportLog::whereIn('branch', $request->attributes->get('allowed_branches', []))
            ->orderByDesc('created_at')->orderByDesc('id');
        if ($branch = $validated['branch'] ?? null) {
            $query->where('branch', $branch);
        }
        if ($type = $request->input('type')) {
            $query->where(function ($q) use ($type) {
                $q->where('report_type', $type)->orWhereJsonContains('files_uploaded', $type);
            });
        }
        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }
        if ($from = $request->input('from')) {
            $query->whereDate('report_date', '>=', $from);
        }
        if ($to = $request->input('to')) {
            $query->whereDate('report_date', '<=', $to);
        }
        if ($user = trim((string) $request->input('user', ''))) {
            $query->where('uploaded_by', 'like', "%{$user}%");
        }
        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('branch', 'like', "%{$search}%")
                    ->orWhere('report_type', 'like', "%{$search}%")
                    ->orWhere('uploaded_by', 'like', "%{$search}%");
            });
        }

        $logs = $query->paginate($validated['limit'] ?? 20);

        return response()->json([
            'success' => true,
            'data' => ImportLogResource::collection($logs->items()),
            'meta' => [
                'total' => $logs->total(),
                'per_page' => $logs->perPage(),
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
            ],
        ]);
    }

    public function rollbackImport(Request $request, int $id, ImportRollbackService $rollback): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $rollback->rollback($id, $request),
        ]);
    }
}
