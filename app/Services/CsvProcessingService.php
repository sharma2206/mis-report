<?php

namespace App\Services;

use App\Enums\Branch;
use App\Imports\BillItemImport;
use App\Imports\CashierCollectionImport;
use App\Imports\ErAdmissionImport;
use App\Imports\IpAdmissionImport;
use App\Imports\PackageConsumptionImport;
use App\Imports\SurgeryImport;
use App\Models\BillItem;
use App\Models\CashierCollection;
use App\Models\ErAdmission;
use App\Models\ImportLog;
use App\Models\IpAdmission;
use App\Models\PackageConsumption;
use App\Models\Surgery;
use App\Repositories\CachedMisRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\Csv\Delimiter;

class CsvProcessingService
{
    /**
     * Process uploaded CSV files for a given branch and date.
     *
     * Key guarantee: each file is imported in its own independent transaction.
     * A failure in one file rolls back only that file; others are unaffected.
     *
     * Soft-delete condition: ONLY `branch = $branch AND DATE(date_col) = $date`.
     * We NEVER derive a delete range from CSV content — the billing date comes
     * exclusively from the user-submitted request field.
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

        // ── Each file is processed independently ─────────────────────────────

        if ($billFile) {
            $r = $this->importFile(
                key: 'bill',
                branch: $branch,
                date: $date,
                file: $billFile,
                model: BillItem::class,
                dateCol: 'bill_date',
                importClass: BillItemImport::class,
                userId: $userId,
                uploadedBy: $uploadedBy,
            );
            $results['bill_items'] = $r['inserted'];
            $results['sources']['bill'] = $r['success'];
            $results['logs']['bill'] = $r;
        }

        if ($cashierFile) {
            $r = $this->importFile(
                key: 'cashier',
                branch: $branch,
                date: $date,
                file: $cashierFile,
                model: CashierCollection::class,
                dateCol: 'collection_date',
                importClass: CashierCollectionImport::class,
                userId: $userId,
                uploadedBy: $uploadedBy,
            );
            $results['cashier_collections'] = $r['inserted'];
            $results['sources']['cashier'] = $r['success'];
            $results['logs']['cashier'] = $r;
        }

        if ($branch === Branch::CHROMEPET && $packageFile) {
            $r = $this->importFile(
                key: 'package',
                branch: $branch,
                date: $date,
                file: $packageFile,
                model: PackageConsumption::class,
                dateCol: 'consumption_date',
                importClass: PackageConsumptionImport::class,
                userId: $userId,
                uploadedBy: $uploadedBy,
            );
            $results['package_consumptions'] = $r['inserted'];
            $results['sources']['package'] = $r['success'];
            $results['logs']['package'] = $r;
        }

        if ($erFile) {
            $r = $this->importFile(
                key: 'er',
                branch: $branch,
                date: $date,
                file: $erFile,
                model: ErAdmission::class,
                dateCol: 'admission_date',
                importClass: ErAdmissionImport::class,
                userId: $userId,
                uploadedBy: $uploadedBy,
            );
            $results['er_admissions'] = $r['inserted'];
            $results['sources']['er'] = $r['success'];
            $results['logs']['er'] = $r;
        }

        if ($ipFile) {
            $r = $this->importFile(
                key: 'ip',
                branch: $branch,
                date: $date,
                file: $ipFile,
                model: IpAdmission::class,
                dateCol: 'admission_date',
                importClass: IpAdmissionImport::class,
                userId: $userId,
                uploadedBy: $uploadedBy,
            );
            $results['ip_admissions'] = $r['inserted'];
            $results['sources']['ip'] = $r['success'];
            $results['logs']['ip'] = $r;
        }

        if ($surgeryFile) {
            $r = $this->importFile(
                key: 'surgery',
                branch: $branch,
                date: $date,
                file: $surgeryFile,
                model: Surgery::class,
                dateCol: 'surgery_date',
                importClass: SurgeryImport::class,
                userId: $userId,
                uploadedBy: $uploadedBy,
            );
            $results['surgeries'] = $r['inserted'];
            $results['sources']['surgery'] = $r['success'];
            $results['logs']['surgery'] = $r;
        }

        // Bust caches after all files are processed
        CachedMisRepository::bustFor($branch->value, $date);
        CachedAnalyticsService::bustForBranch($branch->value);

        return $results;
    }

    /**
     * Import a single CSV file in its own isolated transaction.
     *
     * Flow:
     *   1. Validate the CSV has at least 1 data row.
     *   2. Acquire a MySQL advisory lock (prevents concurrent re-upload collision).
     *   3. BEGIN TRANSACTION
     *       a. Force-delete (permanent) rows WHERE branch=$branch AND DATE(date_col)=$date.
     *          forceDelete() bypasses SoftDeletes so rows are physically removed.
     *       b. Import rows via Laravel Excel (chunk-read + batch-insert).
     *   4. COMMIT (or ROLLBACK on exception — no data is lost on failure).
     *   5. RELEASE advisory lock.
     *   6. Write one ImportLog row with full statistics.
     *
     * @return array{key:string, success:bool, inserted:int, deleted:int, skipped:int,
     *               rows_read:int, errors:int, duration_ms:int, error_message:string|null,
     *               file_name:string, billing_date:string, branch:string}
     */
    private function importFile(
        string $key,
        Branch $branch,
        string $date,
        UploadedFile $file,
        string $model,
        string $dateCol,
        string $importClass,
        ?int $userId,
        ?string $uploadedBy,
    ): array {
        $startMs = (int) round(microtime(true) * 1000);
        $lockName = self::sourceLockName($branch->value, $date, $key);

        $log = [
            'key' => $key,
            'file_name' => basename($file->getClientOriginalName()),
            'billing_date' => $date,
            'branch' => $branch->value,
            'success' => false,
            'rows_read' => 0,
            'deleted' => 0,
            'inserted' => 0,
            'skipped' => 0,
            'duplicates' => 0,
            'errors' => 0,
            'duration_ms' => 0,
            'error_message' => null,
        ];

        try {
            // ── Step 1: Validate CSV has data before doing anything destructive ─
            $rowsRead = $this->countCsvRows($file->getRealPath());
            $log['rows_read'] = $rowsRead;

            if ($rowsRead === 0) {
                throw new \DomainException('CSV file is empty or contains only a header row.');
            }

            // ── Step 2: Advisory lock — serialise concurrent uploads for same key ─
            if ((int) DB::selectOne('SELECT GET_LOCK(?, 120) AS acquired', [$lockName], false)->acquired !== 1) {
                throw new \DomainException('Another import is processing this report date.');
            }

            try {
                // ── Steps 3-4: Per-file transaction ───────────────────────────
                DB::transaction(function () use (
                    $branch, $date, $file, $model, $dateCol, $importClass, $userId, $uploadedBy, $startMs, &$log
                ) {
                    // Force-delete (permanent) rows matching exact branch + exact billing date.
                    // Using forceDelete() instead of delete() so rows are physically removed
                    // and can never appear as ghost/duplicate entries in queries.
                    $deleted = $model::where('tenant_id', \App\Support\TenantContext::id())
                        ->where('branch', $branch->value)
                        ->where($dateCol, $date)
                        ->forceDelete();   // hard delete — bypasses SoftDeletes

                    $log['deleted'] = (int) $deleted;

                    // Import new rows (chunk-read + batch-insert inside the importer)
                    $importer = new $importClass($branch, $date);
                    $this->readCsv($importer, $file, $log['rows_read']);

                    $log['inserted'] = $importer->rowCount ?? 0;
                    if ($log['inserted'] === 0) {
                        throw new \DomainException('No importable rows found. Check the CSV headers and report type.');
                    }
                    $log['skipped'] = max(0, $log['rows_read'] - $log['inserted']);
                    $log['success'] = true;
                    $log['duration_ms'] = (int) round(microtime(true) * 1000) - $startMs;
                    $this->writeImportLog($log, $userId, $uploadedBy, $date);
                });

            } finally {
                // Always release advisory lock regardless of success/failure
                DB::statement('SELECT RELEASE_LOCK(?)', [$lockName]);
            }

        } catch (\Throwable $e) {
            $log['success'] = false;
            $log['errors'] = 1;
            $log['error_message'] = $e instanceof \DomainException
                ? $e->getMessage()
                : 'This file could not be imported. Check the file and selected report date.';

            Log::error("CSV import failed [{$key}]", [
                'branch' => $branch->value,
                'date' => $date,
                'exception_type' => $e::class,
                'error_code' => $e->getCode(),
            ]);
        }

        if ($log['success']) {
            return $log;
        }

        $log['duration_ms'] = (int) round(microtime(true) * 1000) - $startMs;
        try {
            $this->writeImportLog($log, $userId, $uploadedBy, $date);
        } catch (\Throwable $e) {
            Log::error('Failed to write ImportLog', ['exception_type' => $e::class, 'error_code' => $e->getCode()]);
        }

        return $log;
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

    private function readCsv(object $importer, UploadedFile $file, int $rowsRead): void
    {
        $path = $file->getRealPath();
        $settings = config('excel.imports.csv');
        if ($rowsRead <= $importer->chunkSize() || $settings['contiguous']
            || ! in_array($settings['input_encoding'], [Csv::GUESS_ENCODING, 'UTF-8'], true)
            || Csv::guessEncoding($path) !== 'UTF-8') {
            Excel::import($importer, $file);

            return;
        }

        $source = fopen($path, 'rb');
        $chunk = tmpfile();
        if ($source === false || $chunk === false) {
            if (is_resource($source)) {
                fclose($source);
            }
            if (is_resource($chunk)) {
                fclose($chunk);
            }
            throw new \RuntimeException('Could not open CSV import streams.');
        }

        try {
            $enclosure = $settings['enclosure'];
            $escape = $settings['escape_character'];
            $headerStart = fread($source, 3) === "\xEF\xBB\xBF" ? 3 : 0;
            fseek($source, $headerStart);
            $firstLine = fgets($source);
            fseek($source, $headerStart);
            $delimiter = $settings['delimiter'] ?? (new Delimiter($source, $escape, $enclosure))->infer() ?? ',';
            if ($delimiter !== ',' || preg_match('/^sep=.$/i', rtrim($firstLine, "\r\n"))) {
                Excel::import($importer, $file);

                return;
            }

            fseek($source, $headerStart);
            fgetcsv($source, 0, ',', $enclosure, $escape);
            $dataStart = ftell($source);
            fseek($source, $headerStart);
            $header = fread($source, $dataStart - $headerStart);
            $chunkPath = stream_get_meta_data($chunk)['uri'];
            $rowOffset = 0;

            // The spreadsheet CSV reader scans the entire input for each chunk.
            // Give it one record-aligned block at a time to keep the work linear.
            while (! feof($source)) {
                $start = ftell($source);
                $count = 0;
                while ($count < $importer->chunkSize() && fgetcsv($source, 0, ',', $enclosure, $escape) !== false) {
                    $count++;
                }
                if ($count === 0) {
                    break;
                }

                $length = ftell($source) - $start;
                fseek($source, $start);
                rewind($chunk);
                $chunkHeader = "\xEF\xBB\xBFsep=,\n".$header;
                if (! ftruncate($chunk, 0) || fwrite($chunk, $chunkHeader) !== strlen($chunkHeader)
                    || stream_copy_to_stream($source, $chunk, $length) !== $length || ! fflush($chunk)) {
                    throw new \RuntimeException('Could not prepare CSV import chunk.');
                }

                if ($importer instanceof BillItemImport) {
                    $importer->sourceRowOffset = $rowOffset;
                }
                Excel::import($importer, new UploadedFile($chunkPath, 'chunk.csv', 'text/csv', null, true));
                $rowOffset += $count;
            }
        } finally {
            fclose($chunk);
            fclose($source);
        }
    }

    /**
     * Force-delete (permanent) rows for a specific date only.
     * Used by the rollback endpoint where no CSV is available to scan.
     * forceDelete() bypasses SoftDeletes so rows are physically removed.
     */
    public function deleteForBranchDate(Branch $branch, string $date): void
    {
        $b = $branch->value;

        BillItem::where('branch', $b)->whereDate('bill_date', $date)->forceDelete();
        CashierCollection::where('branch', $b)->whereDate('collection_date', $date)->forceDelete();
        ErAdmission::where('branch', $b)->whereDate('admission_date', $date)->forceDelete();
        IpAdmission::where('branch', $b)->whereDate('admission_date', $date)->forceDelete();
        Surgery::where('branch', $b)->whereDate('surgery_date', $date)->forceDelete();

        if ($branch === Branch::CHROMEPET) {
            PackageConsumption::where('branch', $b)->whereDate('consumption_date', $date)->forceDelete();
        }
    }

    /**
     * Roll back only the source represented by a single import log.
     */
    public function deleteSourceForBranchDate(Branch $branch, string $date, string $reportType): int
    {
        $source = match ($reportType) {
            'bill', 'bill_items' => [BillItem::class, 'bill_date'],
            'cashier', 'cashier_collections' => [CashierCollection::class, 'collection_date'],
            'package', 'package_consumptions' => [PackageConsumption::class, 'consumption_date'],
            'er', 'er_admissions' => [ErAdmission::class, 'admission_date'],
            'ip', 'ip_admissions' => [IpAdmission::class, 'admission_date'],
            'surgery', 'surgeries' => [Surgery::class, 'surgery_date'],
            default => throw new \InvalidArgumentException("Unsupported import source [{$reportType}]."),
        };

        [$model, $dateColumn] = $source;

        return (int) $model::where('branch', $branch->value)
            ->whereDate($dateColumn, $date)
            ->forceDelete();
    }

    public const SOURCE_TYPES = [
        'bill' => ['bill_items', 'bill'],
        'cashier' => ['cashier', 'cashier_collections'],
        'package' => ['package', 'package_consumptions'],
        'er' => ['er', 'er_admissions'],
        'ip' => ['ip', 'ip_admissions'],
        'surgery' => ['surgery', 'surgeries'],
    ];

    public static function sourceLockName(string $branch, string $date, string $source): string
    {
        return "mis_import:{$branch}:{$date}:{$source}";
    }

    /**
     * Count data rows in a CSV file (header excluded).
     * Returns 0 if the file cannot be opened or has no data rows.
     */
    private function countCsvRows(string $path): int
    {
        $handle = @fopen($path, 'r');
        if (! $handle) {
            return 0;
        }

        fgetcsv($handle); // skip header

        $count = 0;
        $maximum = max(1, (int) config('imports.max_rows'));
        while (($row = fgetcsv($handle)) !== false) {
            if (array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                $count++;
                if ($count > $maximum) {
                    fclose($handle);
                    throw new \DomainException("CSV row limit exceeded. Maximum allowed rows: {$maximum}.");
                }
            }
        }

        fclose($handle);

        return $count;
    }
}
