<?php

namespace App\Services;

use App\Enums\Branch;
use App\Imports\CashierCollectionImport;
use App\Imports\ErAdmissionImport;
use App\Imports\IpAdmissionImport;
use App\Imports\LabOrderImport;
use App\Imports\RadiologyOrderImport;
use App\Imports\PatientRegistrationImport;
use App\Imports\PackageConsumptionImport;
use App\Imports\SurgeryImport;
use App\Models\ImportLog;
use App\Repositories\CachedMisRepository;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\Csv\Delimiter;

class ReportRangeImport
{
    private const SOURCES = [
        'registration' => ['patient_registrations', 'registration_date', PatientRegistrationImport::class],
        'lab' => ['lab_orders', 'order_date', LabOrderImport::class],
        'radiology' => ['radiology_orders', 'order_date', RadiologyOrderImport::class],
        'cashier' => ['cashier_collections', 'collection_date', CashierCollectionImport::class],
        'package' => ['package_consumptions', 'consumption_date', PackageConsumptionImport::class],
        'surgery' => ['surgeries', 'surgery_date', SurgeryImport::class],
        'ip' => ['ip_admissions', 'admission_date', IpAdmissionImport::class],
        'er' => ['er_admissions', 'admission_date', ErAdmissionImport::class],
    ];

    private const MATCH_COLUMNS = [
        'registration' => ['fingerprint'],
        'lab' => ['fingerprint'],
        'radiology' => ['fingerprint'],
        'cashier' => ['receipt_no', 'uhid', 'visit_id', 'paid_amount', 'payment_mode', 'transaction_type', 'transaction_category'],
        'package' => ['bill_no', 'uhid', 'package_codes', 'package_name', 'package_service_item', 'service_item_amount'],
        'surgery' => ['admission_no', 'uhid', 'surgery_code', 'surgery_name', 'surgery_start'],
        'ip' => ['admission_no', 'uhid'],
        'er' => ['admission_no', 'uhid'],
    ];

    public function handle(UploadedFile $file, string $branch, ?int $user, ?string $name, ?string $approval, string $report = 'admission', ?string $singleDate = null): array
    {
        $tenant = TenantContext::id();
        abort_unless($tenant, 403);
        $selectedBranch = Branch::tryFrom($branch);
        abort_unless($selectedBranch, 422, 'Select a supported branch for report imports.');
        abort_if($report === 'package' && $selectedBranch !== Branch::CHROMEPET, 422, 'Package consumption is supported for Chromepet only.');

        $spool = tmpfile();
        abort_if($spool === false, 500, 'Could not prepare report import.');
        $started = microtime(true);
        $locks = [];
        try {
            [$type, $groups, $admissions, $ignored] = $this->read($file, $selectedBranch, $report, $singleDate, $spool);
            $identity = [$tenant, $user, $branch, $type, hash_file('sha256', $file->getRealPath()), 'append'];
            $approved = null;
            if ($approval !== null) {
                try {
                    [$approvedIdentity, $approved, $expires] = json_decode(Crypt::decryptString($approval), true, 512, JSON_THROW_ON_ERROR);
                } catch (\Exception) {
                    abort(409, 'Preview expired or invalid. Generate a new preview.');
                }
                abort_unless($identity === $approvedIdentity && $expires >= now()->timestamp && is_array($approved),
                    409, 'Preview expired or file changed. Generate a new preview.');
            }

            $confirm = $approved !== null || $singleDate !== null;
            if ($confirm) {
                $requiredLocks = array_unique(array_map(fn ($day) => CsvProcessingService::sourceLockName($branch, $day, $type), array_keys($groups)));
                foreach ($requiredLocks as $lock) {
                    $acquired = (int) DB::selectOne('SELECT GET_LOCK(?, 5) AS acquired', [$lock], false)->acquired === 1;
                    if (! $acquired) {
                        if ($singleDate !== null) {
                            throw new \DomainException('Another import is processing this report.');
                        }
                        abort(409, 'Another import is processing this report.');
                    }
                    $locks[] = $lock;
                }
            }

            $process = function () use ($spool, $groups, $admissions, $ignored, $tenant, $branch, $type, $file, $user, $name, $confirm, $approved, $started) {
                [$existingAdmissions, $admissionHash] = $this->existingAdmissions($type, $tenant, $branch, $admissions);
                abort_if($approved !== null && $approved['admissions'] !== $admissionHash, 409, 'Existing records changed. Generate a new preview.');
                $seen = $existingAdmissions;
                $days = [];
                $snapshots = ['admissions' => $admissionHash];
                foreach ($groups as $day => $offsets) {
                    [$impact, $snapshot] = $this->processDay(
                        $spool, $offsets, $tenant, $branch, $type, $day, $file, $user, $name, $confirm, $approved[$day] ?? null, $seen, $ignored, $started,
                    );
                    $days[] = $impact;
                    $snapshots[$day] = $snapshot;
                }

                return [$days, $snapshots];
            };

            [$days, $snapshots] = $confirm ? DB::transaction($process) : $process();
            if ($confirm) {
                foreach ($days as $day) {
                    if ($day['new'] + $day['updated'] > 0) {
                        CachedMisRepository::bustFor($branch, $day['date']);
                    }
                }
                if (array_sum(array_column($days, 'new')) + array_sum(array_column($days, 'updated')) > 0) {
                    CachedAnalyticsService::bustForBranch($branch);
                }
            }

            return [
                'success' => true, 'branch' => $branch, 'type' => $type, 'days' => $days,
                ...($confirm ? [] : ['approval' => Crypt::encryptString(json_encode(
                    [$identity, $snapshots, now()->addMinutes(15)->timestamp], JSON_THROW_ON_ERROR
                ))]),
            ];
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['file' => [$e->getMessage()]]);
        } catch (QueryException $e) {
            Log::error('Report import failed', ['branch' => $branch, 'report' => $report, 'error_code' => $e->getCode()]);
            throw ValidationException::withMessages(['file' => ['Database validation failed while importing the report.']]);
        } finally {
            foreach (array_reverse($locks) as $lock) {
                DB::selectOne('SELECT RELEASE_LOCK(?)', [$lock], false);
            }
            fclose($spool);
        }
    }

    private function read(UploadedFile $file, Branch $branch, string $report, ?string $singleDate, $spool): array
    {
        $stream = fopen($file->getRealPath(), 'rb');
        abort_if($stream === false, 500, 'Could not read the report CSV.');
        try {
            [$keys, $delimiter, $enclosure, $escape] = $this->readHeader($stream, $file, $singleDate !== null);
            $type = $this->reportType($report, $keys);
            [, $dateColumn, $mapperClass] = self::SOURCES[$type];
            if ($singleDate === null) {
                $this->validateRangeHeaders($type, $keys);
            }
            $admissionRange = $report === 'admission';
            $prefix = $admissionRange ? $this->admissionPrefix($branch, $type) : null;
            $width = count($keys);
            $widthErrors = 0;
            $examples = [];
            $groups = $errors = $admissions = [];
            $mismatches = $ignored = 0;
            $firstMismatch = null;
            $number = 1;
            $today = now()->toDateString();
            $cashierFooter = false;
            while (($row = fgetcsv($stream, 0, $delimiter, $enclosure, $escape)) !== false) {
                if (++$number - 1 > config('imports.max_rows')) {
                    $errors[] = 'CSV exceeds the configured row limit.';
                    break;
                }
                if (!array_filter($row, fn ($value) => trim((string) $value) !== '')) {
                    continue;
                }
                if ($type === 'cashier' && $this->isCashierSummaryRow($row, $keys, $cashierFooter)) {
                    $cashierFooter = true;
                    continue;
                }
                if (count($row) < $width || array_filter(array_slice($row, $width), fn ($value) => trim((string) $value) !== '')) {
                    $widthErrors++;
                    if ($widthErrors <= 5) {
                        $examples[] = $number.' ('.count($row).')';
                    }
                    continue;
                }
                $cashierFooter = false;
                $fields = array_combine($keys, array_slice($row, 0, $width));
                $admission = $this->text($fields['admission_no'] ?? null);
                if ($admissionRange && $admission !== '' && ! $this->matchesPrefix($admission, $branch, $prefix)) {
                    $mismatches++;
                    $firstMismatch ??= $number;
                    continue;
                }

                try {
                    if ($admissionRange && $admission === '') {
                        throw new \DomainException('Admission number is missing.');
                    }
                    if (($type === 'cashier' && (float) ($fields['paid_amount'] ?? 0) == 0 && CashierCollectionImport::receiptNumber($fields) === '')
                        || ($type === 'package' && $this->text($fields['package_service_type'] ?? null) !== 'PHARMACY')) {
                        $ignored++;
                        continue;
                    }
                    $day = $singleDate ?? match ($type) {
                        'ip', 'er' => $this->admissionDate($fields['admission_date_time'] ?? ''),
                        'lab' => LabOrderImport::reportDate($fields),
                        'radiology' => RadiologyOrderImport::reportDate($fields),
                        'registration' => PatientRegistrationImport::reportDate($fields),
                        'cashier' => CashierCollectionImport::reportDate($fields),
                        'surgery' => SurgeryImport::reportDate($fields),
                        'package' => PackageConsumptionImport::reportDate($fields),
                    };
                    if ($day === null || $day > $today) {
                        throw new \DomainException('Invalid, missing or future report date.');
                    }
                    $item = (new $mapperClass($branch, $day))->mapRow($fields);
                    if ($item === null) {
                        if ($singleDate === null) {
                            throw new \DomainException('Missing record identifier.');
                        }
                        $ignored++;
                        continue;
                    }
                    if (in_array($type, ['ip', 'er'], true) && $this->text($item['admission_no']) !== '') {
                        $admissions[$this->text($item['admission_no'])] = true;
                    }
                    $groups[$item[$dateColumn]][] = ftell($spool);
                    $record = json_encode($item, JSON_THROW_ON_ERROR)."\n";
                    if (fwrite($spool, $record) !== strlen($record)) {
                        throw new \RuntimeException('Could not prepare report records.');
                    }
                } catch (\DomainException|\JsonException $e) {
                    if (count($errors) < 50) {
                        $errors[] = "CSV record {$number}: ".$e->getMessage();
                    }
                }
            }
            if ($widthErrors > 0) {
                $errors[] = "{$widthErrors} CSV record(s) differ from the expected {$width} columns. Record (actual columns): "
                    .implode(', ', $examples).'. Check missing fields and quote fields containing commas or line breaks.';
            }
            if ($mismatches > 0) {
                $label = $branch->label();
                $reportLabel = strtoupper($type);
                array_unshift($errors, "{$mismatches} CSV record(s), starting at record {$firstMismatch}, do not match the admission number mapping for {$label} {$reportLabel} ({$prefix}). Check the selected branch and report type.");
            }
            if ($errors || ! $groups) {
                throw ValidationException::withMessages(['file' => $errors ?: ['No importable report records found.']]);
            }
            ksort($groups);

            return [$type, $groups, array_map('strval', array_keys($admissions)), $singleDate === null ? 0 : $ignored];
        } finally {
            fclose($stream);
        }
    }

    private function readHeader($stream, UploadedFile $file, bool $singleDay): array
    {
        $encoding = Csv::guessEncodingBom($file->getRealPath());
        if ($singleDay) {
            $configuredEncoding = config('excel.imports.csv.input_encoding', Csv::GUESS_ENCODING);
            if ($configuredEncoding !== Csv::GUESS_ENCODING) {
                $encoding = $configuredEncoding;
            } elseif ($encoding === '' && $file->getSize() <= 20 * 1024 * 1024) {
                $encoding = Csv::guessEncoding($file->getRealPath());
            }
        }

        $enclosure = config('excel.imports.csv.enclosure', '"');
        $escape = $singleDay ? config('excel.imports.csv.escape_character', '') : '';
        $delimiter = config('excel.imports.csv.delimiter');
        $headerStart = fread($stream, 3) === "\xEF\xBB\xBF" ? 3 : 0;
        fseek($stream, $headerStart);
        if ($encoding !== '' && $encoding !== 'UTF-8') {
            if (! stream_filter_append($stream, "convert.iconv.{$encoding}/UTF-8", STREAM_FILTER_READ)) {
                throw new \DomainException('The CSV encoding could not be read.');
            }
            $delimiter ??= ',';
        }
        if ($delimiter === null && $singleDay) {
            $detector = new Delimiter($stream, $escape, $enclosure);
            if ($detector->linesCounted() > 0) {
                $delimiter = $detector->infer();
            }
            fseek($stream, $headerStart);
        }
        $delimiter ??= ',';
        $header = preg_replace('/^\xEF\xBB\xBF/', '', (string) fgets($stream));
        if (preg_match('/^sep=(.)\s*$/i', $header, $matches)) {
            $delimiter = $matches[1];
            $header = (string) fgets($stream);
        }
        $keys = HeadingRowFormatter::format(str_getcsv(rtrim($header, "\r\n"), $delimiter, $enclosure, $escape));

        return [$keys, $delimiter, $enclosure, $escape];
    }

    private function reportType(string $report, array $keys): string
    {
        if ($report === 'admission') {
            $ip = in_array('ip_conversion_date_time', $keys, true);
            $er = in_array('arrival_time', $keys, true);
            if ($ip === $er || ! in_array('admission_no', $keys, true) || ! in_array('admission_date_time', $keys, true)) {
                throw new \DomainException('Ambiguous admission report headers. Use the original IP or ER export.');
            }

            return $ip ? 'ip' : 'er';
        }

        return $report;
    }

    private function validateRangeHeaders(string $type, array $keys): void
    {
        $error = match ($type) {
            'registration' => count(array_intersect(['registration_date_and_time', 'uhid', 'facility_name', 'registration_type'], $keys)) === 4
                ? null : 'Use a Patient Registration CSV with registration timestamp, UHID, facility and registration type.',
            'lab' => in_array('service_name', $keys, true) && in_array('service_date', $keys, true) && in_array('accession_no', $keys, true)
                ? null : 'Use a Laboratory Order Detail CSV with service name, accession number and service date.',
            'radiology' => in_array('service_item_name', $keys, true) && in_array('booking_date_time', $keys, true) && in_array('accession_no', $keys, true)
                ? null : 'Use a Radiology Order Detail CSV with service item name, accession number and booking date.',
            'cashier' => array_intersect(CashierCollectionImport::DATE_COLUMNS, $keys)
                ? null : 'Use a Cashier Collection CSV with a Receipt/Refund Date Time column.',
            'surgery' => in_array('surgery_name', $keys, true) && array_intersect(SurgeryImport::DATE_COLUMNS, $keys)
                ? null : 'Use a Surgery Detail CSV with a Surgery Name column and a surgery start or scheduled date column.',
            'package' => in_array('package_service_type', $keys, true) && array_intersect(PackageConsumptionImport::DATE_COLUMNS, $keys)
                ? null : 'Use a Package Consumption CSV with a package service type and a consumption date column.',
            default => null,
        };
        if ($error !== null) {
            throw new \DomainException($error);
        }
    }

    private function isCashierSummaryRow(array $row, array $keys, bool $inFooter): bool
    {
        if (count($row) < 2 || array_filter(array_slice($row, 2), fn ($value) => trim((string) $value) !== '')) {
            return false;
        }

        $label = $this->text($row[0]);
        $amount = trim((string) $row[1]);
        if (!preg_match('/^[+-]?\d+(?:,\d{2,3})*(?:\.\d+)?$/', $amount)) {
            return false;
        }

        // The export starts its summary with Total Collection, then reports the
        // payment modes and refund/net subtotals for each collection category.
        if ($label === 'TOTAL COLLECTION') {
            return true;
        }
        if (!$inFooter) {
            return false;
        }
        if (preg_match('/^(?:(?:AR|COMPANY):\s*)?(?:TOTAL COLLECTION|REFUND|NET COLLECTION)$/', $label)) {
            return true;
        }

        $paymentColumn = HeadingRowFormatter::format([$label])[0];
        $start = array_search('security_deposit', $keys, true);
        $paymentColumns = $start === false ? $keys : array_slice($keys, $start + 1);

        return in_array($paymentColumn, $paymentColumns, true);
    }

    private function admissionDate(string $value): ?string
    {
        $value = strtolower(trim($value));
        foreach (['d/m/Y, h:i a', 'Y-m-d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private function admissionPrefix(Branch $branch, string $type): string
    {
        $prefix = $this->text(config("imports.admission_prefixes.{$branch->value}.{$type}"));
        if ($prefix === '') {
            $label = $branch->label();
            $reportLabel = strtoupper($type);
            throw new \DomainException("Multi-day {$reportLabel} imports for {$label} require a configured admission number prefix. Ask your administrator to set the approved HIMS prefix.");
        }

        return $prefix;
    }

    private function matchesPrefix(string $admission, Branch $branch, string $prefix): bool
    {
        if (! str_starts_with($admission, $prefix)) {
            return false;
        }
        foreach (config('imports.admission_prefixes') as $key => $prefixes) {
            if ($key === $branch->value) {
                continue;
            }
            foreach ($prefixes as $otherPrefix) {
                $otherPrefix = $this->text($otherPrefix);
                if (str_starts_with($otherPrefix, $prefix) && str_starts_with($admission, $otherPrefix)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function existingAdmissions(string $type, int $tenant, string $branch, array $admissions): array
    {
        $seen = [];
        $hash = hash_init('sha256');
        foreach (array_chunk($admissions, 500) as $chunk) {
            $columns = $type === 'ip' ? ['id', 'admission_no', 'discharge_date', 'discharge_type', 'actual_los', 'status'] : ['id', 'admission_no'];
            $rows = DB::table(self::SOURCES[$type][0])->useWritePdo()
                ->where('tenant_id', $tenant)->where('branch', $branch)->whereNull('deleted_at')
                ->whereIn('admission_no', $chunk)->select($columns)->lazyById(1000);
            foreach ($rows as $row) {
                $key = $this->text($row->admission_no);
                $seen[$key] = $type === 'ip' ? (array) $row : true;
                hash_update($hash, serialize((array) $row));
            }
        }

        return [$seen, hash_final($hash)];
    }

    private function processDay($spool, array $offsets, int $tenant, string $branch, string $type, string $day, UploadedFile $file,
        ?int $user, ?string $name, bool $confirm, ?string $approved, array &$seen, int $ignored, float $started): array
    {
        [$table, $dateColumn] = self::SOURCES[$type];
        $columns = self::MATCH_COLUMNS[$type];
        $counts = [];
        $existing = 0;
        $hash = hash_init('sha256');
        $rows = DB::table($table)->useWritePdo()->where('tenant_id', $tenant)->where('branch', $branch)
            ->where($dateColumn, $day)->whereNull('deleted_at')->select('id', ...$columns)->lazyById(1000);
        foreach ($rows as $row) {
            $signature = $this->signature((array) $row, $columns);
            $counts[$signature] = ($counts[$signature] ?? 0) + 1;
            hash_update($hash, serialize([$row->id, $signature]));
            $existing++;
        }
        $snapshot = hash_final($hash);
        abort_if($approved !== null && $approved !== $snapshot, 409, 'Existing records changed. Generate a new preview.');

        $log = $confirm ? ImportLog::create([
            'branch' => $branch, 'report_type' => $type, 'report_date' => $day,
            'period_from' => $day, 'period_to' => $day, 'files_uploaded' => [$type],
            'uploaded_by' => $name ?? 'system', 'user_id' => $user, 'status' => 'success',
            'notes' => json_encode(['file_name' => basename($file->getClientOriginalName()), 'mode' => 'append'], JSON_INVALID_UTF8_SUBSTITUTE),
        ]) : null;
        $new = 0;
        $updates = [];
        $batch = [];
        $timestamp = now();
        foreach ($offsets as $offset) {
            fseek($spool, $offset);
            $item = json_decode(fgets($spool), true, 512, JSON_THROW_ON_ERROR);
            if ($type === 'ip' && $item['actual_los'] !== null) {
                $item['actual_los'] = round($item['actual_los'], 2);
            }
            if (in_array($type, ['ip', 'er'], true) && ($admission = $this->text($item['admission_no'])) !== '') {
                if (isset($seen[$admission])) {
                    if ($type === 'ip' && is_array($seen[$admission]) && $item['discharge_date'] !== null) {
                        $stored = $seen[$admission];
                        $before = $after = [];
                        foreach (['discharge_date', 'discharge_type', 'actual_los', 'status'] as $field) {
                            if ($item[$field] !== null && ($stored[$field] === null || $item[$field] != $stored[$field])) {
                                $before[$field] = $stored[$field];
                                $after[$field] = $item[$field];
                            }
                        }
                        if ($after) {
                            $updates[] = ['id' => $stored['id'], 'before' => $before, 'after' => $after];
                            $seen[$admission] = array_replace($stored, $after);
                            if ($log !== null) {
                                DB::table($table)->where('id', $stored['id'])->where('tenant_id', $tenant)
                                    ->where('branch', $branch)->update($after + ['updated_at' => $timestamp]);
                            }
                        }
                    }
                    continue;
                }
                $seen[$admission] = true;
            } else {
                // Consume each existing match once to preserve repeated report lines.
                $signature = $this->signature($item, $columns);
                if (($counts[$signature] ?? 0) > 0) {
                    $counts[$signature]--;
                    continue;
                }
            }
            $new++;
            if ($log !== null) {
                $batch[] = [...$item, 'tenant_id' => $tenant, 'import_log_id' => $log->id, 'created_at' => $timestamp, 'updated_at' => $timestamp];
                if (count($batch) === 500) {
                    DB::table($table)->insert($batch);
                    $batch = [];
                }
            }
        }
        $updated = count($updates);
        $duplicates = count($offsets) - $new - $updated;
        if ($log !== null) {
            if ($batch) {
                DB::table($table)->insert($batch);
            }
            $log->update([
                'rows_imported' => $new, 'rows_skipped' => $duplicates + $ignored,
                'notes' => json_encode(['file_name' => basename($file->getClientOriginalName()), 'mode' => 'append',
                    'rows_updated' => $updated, 'discharge_updates' => $updates], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
                'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            ]);
        }

        return [[
            'date' => $day, 'incoming' => count($offsets) + $ignored, 'existing' => $existing,
            'new' => $new, 'updated' => $updated, 'duplicates' => $duplicates, 'skipped' => $duplicates + $ignored, 'replace' => 0, 'errors' => [],
        ], $snapshot];
    }

    private function signature(array $item, array $columns): string
    {
        $values = array_map(fn ($column) => match ($column) {
            'paid_amount', 'service_item_amount' => number_format((float) ($item[$column] ?? 0), 2, '.', ''),
            default => $this->text($item[$column] ?? null),
        }, $columns);

        return hash('sha256', serialize($values));
    }

    private function text(mixed $value): string
    {
        return mb_strtoupper(trim((string) $value));
    }
}
