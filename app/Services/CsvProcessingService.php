<?php

namespace App\Services;

use App\Enums\Branch;
use App\Models\BillItem;
use App\Models\CashierCollection;
use App\Models\ErAdmission;
use App\Models\ImportLog;
use App\Models\IpAdmission;
use App\Models\PackageConsumption;
use App\Models\Surgery;
use App\Repositories\CachedMisRepository;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;

class CsvProcessingService
{
    /**
     * Process uploaded CSV files for a given branch and date.
     *
     * Key guarantee: each file is imported in its own independent transaction.
     * A failure in one file rolls back only that file; others are unaffected.
     *
     * @return array{
     *   bill_items:int, cashier_collections:int, package_consumptions:int,
     *   er_admissions:int, ip_admissions:int, surgeries:int,
     *   sources:array<string,bool>, logs:array<string,array>
     * }
     */
    public function process(
        Branch $branch,
        string $date,
        ?UploadedFile $billFile = null,
        ?UploadedFile $cashierFile = null,
        ?UploadedFile $packageFile = null,
        ?UploadedFile $erFile = null,
        ?UploadedFile $ipFile = null,
        ?UploadedFile $surgeryFile = null,
        ?int $userId = null,
        ?string $uploadedBy = null,
    ): array {
        $results = [
            'bill_items' => 0,
            'cashier_collections' => 0,
            'package_consumptions' => 0,
            'er_admissions' => 0,
            'ip_admissions' => 0,
            'surgeries' => 0,
            'sources' => [
                'bill' => false,
                'cashier' => false,
                'package' => false,
                'er' => false,
                'ip' => false,
                'surgery' => false,
            ],
            'logs' => [],
        ];

        $files = [
            'bill' => [$billFile, 'bill_items'],
            'cashier' => [$cashierFile, 'cashier_collections'],
            'package' => [$branch === Branch::CHROMEPET ? $packageFile : null, 'package_consumptions'],
            'er' => [$erFile, 'er_admissions'],
            'ip' => [$ipFile, 'ip_admissions'],
            'surgery' => [$surgeryFile, 'surgeries'],
        ];
        foreach ($files as $type => [$file, $resultKey]) {
            if ($file === null) {
                continue;
            }
            $log = $this->importFile($type, $file, $branch, $date, $userId, $uploadedBy);
            $results[$resultKey] = $log['inserted'];
            $results['sources'][$type] = $log['success'];
            $results['logs'][$type] = $log;
        }

        // Bust caches after all files are processed
        CachedMisRepository::bustFor($branch->value, $date);
        CachedAnalyticsService::bustForBranch($branch->value);

        return $results;
    }

    private function importFile(string $type, UploadedFile $file, Branch $branch, string $date, ?int $userId, ?string $uploadedBy): array
    {
        $started = microtime(true);
        $metadata = [
            'key' => $type, 'branch' => $branch->value, 'billing_date' => $date,
            'file_name' => basename($file->getClientOriginalName()), 'deleted' => 0,
        ];
        try {
            $result = $type === 'bill'
                ? app(BillItemCsvImport::class)->handle($file, $branch, $userId, $uploadedBy, singleDate: $date)
                : app(ReportRangeImport::class)->handle($file, $branch->value, $userId, $uploadedBy, null, $type, $date);
            $day = $result['days'][0];

            return [
                ...$metadata, 'success' => true, 'inserted' => $day['new'], 'skipped' => $day['skipped'] ?? $day['duplicates'],
                'duplicates' => $day['duplicates'], 'updated' => $day['updated'] ?? 0, 'rows_read' => $day['incoming'],
                'errors' => 0, 'error_message' => null, 'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            ];
        } catch (\Illuminate\Validation\ValidationException $e) {
            $log = [
                ...$metadata, 'success' => false, 'inserted' => 0,
                'skipped' => 0, 'duplicates' => 0, 'rows_read' => 1, 'errors' => 1,
                'duration_ms' => (int) ((microtime(true) - $started) * 1000), 'error_message' => implode(' ', $e->errors()['file'] ?? [$e->getMessage()]),
            ];
            $this->writeImportLog($log, $userId, $uploadedBy, $date);

            return $log;
        }
    }

    private function writeImportLog(array $log, ?int $userId, ?string $uploadedBy, string $date): void
    {
        $type = $log['key'] === 'bill' ? 'bill_items' : $log['key'];
        $attributes = [
            'branch' => $log['branch'],
            'report_type' => $type,
            'report_date' => $date,
            'uploaded_by' => $uploadedBy ?? 'system',
            'user_id' => $userId,
            'files_uploaded' => [$type],
            'rows_imported' => $log['inserted'],
            'rows_skipped' => $log['skipped'],
            'rows_errored' => $log['errors'],
            'period_from' => $date,
            'period_to' => $date,
            'duration_ms' => $log['duration_ms'],
            'status' => $log['success'] ? 'success' : ($log['rows_read'] === 0 ? 'skipped' : 'failed'),
            'notes' => json_encode([
                'file_name' => $log['file_name'],
                'billing_date' => $log['billing_date'],
                'rows_read' => $log['rows_read'],
                'rows_deleted' => $log['deleted'],
                'rows_inserted' => $log['inserted'],
                'rows_skipped' => $log['skipped'],
                'error' => $log['error_message'],
            ], JSON_UNESCAPED_UNICODE),
        ];
        ImportLog::create($attributes);
    }

    /**
     * Roll back only the source represented by a single import log.
     */
    public function deleteSourceForBranchDate(Branch $branch, string $date, string $reportType, ?int $importLogId = null): int
    {
        $source = match ($reportType) {
            'bill', 'bill_items' => [BillItem::class, 'bill_date'],
            'cashier', 'cashier_collections' => [CashierCollection::class, 'collection_date'],
            'package', 'package_consumptions' => [PackageConsumption::class, 'consumption_date'],
            'er', 'er_admissions' => [ErAdmission::class, 'admission_date'],
            'ip', 'ip_admissions' => [IpAdmission::class, 'admission_date'],
            'lab' => [\App\Models\LabOrder::class, 'order_date'],
            'radiology' => [\App\Models\RadiologyOrder::class, 'order_date'],
            'registration' => [\App\Models\PatientRegistration::class, 'registration_date'],
            'surgery', 'surgeries' => [Surgery::class, 'surgery_date'],
            default => throw new \InvalidArgumentException("Unsupported import source [{$reportType}]."),
        };

        [$model, $dateColumn] = $source;

        return (int) $model::where('tenant_id', TenantContext::id())->where('branch', $branch->value)
            ->whereDate($dateColumn, $date)
            ->when($importLogId !== null, fn ($query) => $query->where('import_log_id', $importLogId))
            ->forceDelete();
    }

    public const SOURCE_TYPES = [
        'registration' => ['registration'],
        'lab' => ['lab'],
        'radiology' => ['radiology'],
        'bill' => ['bill_items', 'bill'],
        'cashier' => ['cashier', 'cashier_collections'],
        'package' => ['package', 'package_consumptions'],
        'er' => ['er', 'er_admissions'],
        'ip' => ['ip', 'ip_admissions'],
        'surgery' => ['surgery', 'surgeries'],
    ];

    public static function sourceLockName(string $branch, string $date, string $source): string
    {
        if (in_array($source, ['ip', 'er'], true)) {
            return "mis_import:{$branch}:{$source}";
        }

        return "mis_import:{$branch}:{$date}:{$source}";
    }
}
