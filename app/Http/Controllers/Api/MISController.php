<?php

namespace App\Http\Controllers\Api;

use App\Enums\Branch;
use App\Exports\BRMExport;
use App\Exports\MisCsvExport;
use App\Exports\MISExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\MISRequest;
use App\Jobs\EmailReportJob;
use App\Models\AuditLog;
use App\Services\MISService;
use App\Support\TenantContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Maatwebsite\Excel\Excel;

class MISController extends Controller
{
    public function __construct(private MISService $misService) {}

    /**
     * Display the MIS report.
     */
    public function show(MISRequest $request, string $branch, string $date): JsonResponse
    {

        $data = $this->misService->generateMIS($request->branch(), $request->reportDate());

        AuditLog::record('report_viewed', ['branch' => $branch, 'date' => $date], $branch, $date, $request);

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Export the MIS report to Excel.
     *
     * @return BinaryFileResponse|JsonResponse
     */
    public function export(MISRequest $request, string $branch, string $date)
    {

        $data = $this->misService->generateMIS($request->branch(), $request->reportDate());

        $filename = $this->formatReportFilename($request->branch(), $request->reportDate());

        AuditLog::record('export_excel', ['branch' => $branch, 'date' => $date], $branch, $date, $request);

        return \Maatwebsite\Excel\Facades\Excel::download(
            new MISExport($data),
            "{$filename}.xlsx"
        );
    }

    /**
     * Export the MIS report to PDF.
     *
     * @return Response|JsonResponse
     */
    public function exportPdf(MISRequest $request, string $branch, string $date)
    {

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
        $data = $this->misService->generateMIS($request->branch(), $request->reportDate());
        $filename = $this->formatReportFilename($request->branch(), $request->reportDate(), 'MIS');
        AuditLog::record('export_csv', ['branch' => $branch, 'date' => $date], $branch, $date, $request);

        return \Maatwebsite\Excel\Facades\Excel::download(new MisCsvExport($data), "{$filename}.csv", Excel::CSV);
    }

    /**
     * Queue an email of the PDF report to a given address.
     * POST /api/mis/{branch}/{date}/email   body: { "to": "email@example.com" }
     */
    public function emailReport(MISRequest $request, string $branch, string $date): JsonResponse
    {
        $request->validate(['to' => 'required|email']);
        $data = $this->misService->generateMIS($request->branch(), $request->reportDate());

        EmailReportJob::dispatch($data, $request->input('to'), $branch, $date, TenantContext::id(), $request->user()->id);
        AuditLog::record('email_queued', ['to' => $request->input('to'), 'branch' => $branch, 'date' => $date], $branch, $date, $request);

        return response()->json(['success' => true, 'message' => 'Report email queued successfully.']);
    }

    /**
     * Get dashboard summary for all branches on a given date.
     */
    public function dashboard(Request $request, string $date): JsonResponse
    {
        $summary = $this->misService->getDashboardSummary($date, $request->attributes->get('allowed_branches', []));

        return response()->json([
            'success' => true,
            'data' => $summary,
        ]);
    }

    /**
     * Print-preview page (browser prints / saves to PDF).
     * GET /print/{branch}/{date}
     */
    public function printPreview(MISRequest $request): View
    {
        $branch = $request->branch();
        $date = $request->reportDate();
        $data = $this->misService->generateMIS($branch, $date);

        return view('print_preview', ['data' => $data, 'branch' => $branch->value, 'date' => $date]);
    }

    /**
     * Export doctor-wise BRM (Business Revenue Management) report as multi-sheet Excel.
     * Sheets: ER IP | OP SERVICES | OP CONSULTATIONS
     * Query params: from=Y-m-d&to=Y-m-d&report=ibr (Chromepet only)
     */
    public function exportBrm(Request $request, string $branch)
    {
        $branchEnum = Branch::from($branch);
        $validated = $request->validate([
            'report' => ['sometimes', 'in:ibr'],
            'from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'to' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        $report = $validated['report'] ?? null;
        abort_if($report === 'ibr' && $branchEnum !== Branch::CHROMEPET, 422, 'The IBR export requires the Chromepet branch.');
        $ibr = $branchEnum === Branch::CHROMEPET ? $report === 'ibr' : null;

        $from = $validated['from'] ?? Carbon::today()->toDateString();
        $to = $validated['to'] ?? $from;
        abort_if($to < $from, 422, 'End date must be on or after the start date.');

        $toDt = Carbon::createFromFormat('Y-m-d', $to);

        $branchShort = $ibr ? 'IBR' : match ($branchEnum) {
            Branch::CHROMEPET => 'CHR',
            Branch::ORAGADAM => 'ORG',
        };
        $endDate = strtoupper($toDt->format('Md'));
        $filename = "BRM-{$branchShort}-{$endDate}";

        AuditLog::record('export_brm', [
            'branch' => $branch,
            'report' => $ibr ? 'ibr' : $branch,
            'from' => $from,
            'to' => $to,
        ], $branch, $from, $request);

        return \Maatwebsite\Excel\Facades\Excel::download(
            new BRMExport($branchEnum->value, $from, $to, $ibr),
            "{$filename}.xlsx"
        );
    }

    private function formatReportFilename(Branch $branchEnum, string $date, string $prefix = 'Sales VS Collection'): string
    {
        $dt = Carbon::createFromFormat('Y-m-d', $date);
        $formattedDate = $dt->format('jS F Y');

        return "{$prefix} {$formattedDate}({$branchEnum->label()})";
    }
}
