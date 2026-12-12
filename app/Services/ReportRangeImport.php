<?php

namespace App\Services;

use App\Enums\Branch;
use App\Imports\BillItemImport;
use App\Imports\CashierCollectionImport;
use App\Imports\SurgeryImport;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;

class ReportRangeImport
{
    public function handle(UploadedFile $file, string $branch, int $user, string $name, ?string $approval, string $report = 'admission'): array
    {
        $tenant = TenantContext::id();
        abort_unless($tenant, 403);
        abort_unless(Branch::tryFrom($branch), 422, 'Select a supported branch for report imports.');
        [$type, $headers, $groups, $errors] = $this->read($file, $branch, $report);
        if ($errors || !$groups) {
            throw ValidationException::withMessages(['file' => $errors ?: ['No report records found.']]);
        }

        $identity = [$tenant, $user, $branch, $type, hash_file('sha256', $file->getRealPath())];
        $snapshot = function (bool $lock = false) use ($groups, $tenant, $branch, $type) {
            [$table, $dateColumn] = match ($type) {
                'ip' => ['ip_admissions', 'admission_date'],
                'er' => ['er_admissions', 'admission_date'],
                'surgery' => ['surgeries', 'surgery_date'],
                'bill_items' => ['bill_items', 'bill_date'],
                'cashier' => ['cashier_collections', 'collection_date'],
            };
            $impact = $hashes = [];
            foreach ($groups as $day => $rows) {
                $existing = DB::table($table)->where('tenant_id', $tenant)->where('branch', $branch)
                    ->where($dateColumn, $day)->orderBy('id')->when($lock, fn ($query) => $query->lockForUpdate())->get();
                $matches = in_array($type, ['ip', 'er'], true) ? count(array_intersect_key(
                    $rows, $existing->keyBy(fn ($row) => strtoupper(trim((string) $row->admission_no)))->all()
                )) : null;
                $impact[] = [
                    'date' => $day, 'incoming' => count($rows), 'existing' => $existing->count(),
                    'new' => $matches === null ? null : count($rows) - $matches, 'duplicates' => $matches,
                    'replace' => $existing->count(), 'errors' => [],
                ];
                $hashes[] = hash('sha256', serialize($existing->all()));
            }

            return [$impact, $hashes];
        };

        if ($approval === null) {
            [$impact, $hashes] = $snapshot();

            return ['branch' => $branch, 'type' => $type, 'days' => $impact,
                'approval' => Crypt::encryptString(json_encode([$identity, $hashes, now()->addMinutes(15)->timestamp], JSON_THROW_ON_ERROR))];
        }

        try {
            [$approvedIdentity, $approvedHashes, $expires] = json_decode(Crypt::decryptString($approval), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Exception) {
            abort(409, 'Preview expired or invalid. Generate a new preview.');
        }
        abort_unless($identity === $approvedIdentity && $expires >= now()->timestamp, 409, 'Preview expired or file changed. Generate a new preview.');
        $sourceKey = $type === 'bill_items' ? 'bill' : $type;
        $locks = [];
        try {
            foreach (array_keys($groups) as $day) {
                $lock = CsvProcessingService::sourceLockName($branch, $day, $sourceKey);
                abort_unless((int) DB::selectOne('SELECT GET_LOCK(?, 5) AS acquired', [$lock], false)->acquired === 1, 409, 'Another import is processing this date.');
                $locks[] = $lock;
            }

            try {
                return DB::transaction(function () use ($snapshot, $approvedHashes, $groups, $headers, $file, $branch, $type, $user, $name) {
                    [$impact, $hashes] = $snapshot(true);
                    abort_unless($hashes === $approvedHashes, 409, 'Existing records changed. Generate a new preview.');
                    foreach ($groups as $day => $rows) {
                        $this->importDay($file, $headers, $rows, $day, Branch::from($branch), $type, $user, $name);
                    }

                    return ['success' => true, 'days' => $impact];
                });
            } catch (\Illuminate\Database\QueryException) {
                throw ValidationException::withMessages(['file' => ['Database validation failed. No dates were replaced.']]);
            }
        } finally {
            foreach (array_reverse($locks) as $lock) {
                DB::selectOne('SELECT RELEASE_LOCK(?)', [$lock]);
            }
        }
    }

    private function read(UploadedFile $file, string $branch, string $report): array
    {
        $stream = fopen($file->getRealPath(), 'rb');
        try {
            $headers = fgetcsv($stream, 0, ',', '"', '') ?: [];
            if ($headers) {
                $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
            }
            $keys = HeadingRowFormatter::format($headers);
            if (in_array($report, ['surgery', 'bill_items', 'cashier'], true)) {
                return $this->readDatedRows($stream, $headers, $keys, $report);
            }
            $ip = in_array('ip_conversion_date_time', $keys, true);
            $er = in_array('arrival_time', $keys, true);
            $id = array_search('admission_no', $keys, true);
            $date = array_search('admission_date_time', $keys, true);
            if ($ip === $er || $id === false || $date === false) {
                throw ValidationException::withMessages(['file' => ['Ambiguous admission report headers. Use the original IP or ER export.']]);
            }
            $type = $ip ? 'ip' : 'er';
            $branchLabel = Branch::from($branch)->label();
            $reportLabel = strtoupper($type);
            $prefix = strtoupper(trim((string) config("imports.admission_prefixes.{$branch}.{$type}")));
            if ($prefix === '') {
                throw ValidationException::withMessages([
                    'file' => ["Multi-day {$reportLabel} imports for {$branchLabel} require a configured admission number prefix. Ask your administrator to set the approved HIMS prefix."],
                ]);
            }

            // Oragadam's prefix begins with Chromepet's. A more specific match takes precedence.
            $otherPrefixes = [];
            foreach (config('imports.admission_prefixes') as $key => $prefixes) {
                if ($key === $branch) {
                    continue;
                }
                foreach ($prefixes as $otherPrefix) {
                    $otherPrefix = strtoupper(trim((string) $otherPrefix));
                    if (strlen($otherPrefix) >= strlen($prefix) && str_starts_with($otherPrefix, $prefix)) {
                        $otherPrefixes[] = $otherPrefix;
                    }
                }
            }
            $matchesBranch = static function (string $admission) use ($prefix, $otherPrefixes): bool {
                if (! str_starts_with($admission, $prefix)) {
                    return false;
                }
                foreach ($otherPrefixes as $otherPrefix) {
                    if (str_starts_with($admission, $otherPrefix)) {
                        return false;
                    }
                }

                return true;
            };

            $groups = $errors = $seen = [];
            $prefixMismatches = 0;
            $firstMismatch = null;
            $number = 1;
            while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                $number++;
                if ($number - 1 > config('imports.max_rows')) {
                    $errors[] = 'CSV exceeds the configured row limit.';
                    break;
                }
                $admission = strtoupper(trim((string) ($row[$id] ?? '')));
                $raw = trim((string) ($row[$date] ?? ''));
                $parsed = \DateTimeImmutable::createFromFormat('!d/m/Y, h:i a', $raw);
                if (!$parsed || ($parsed->format('d/m/Y, h:i a') !== strtolower($raw))) {
                    $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
                    if (!$parsed || $parsed->format('Y-m-d') !== $raw) {
                        $parsed = null;
                    }
                }
                $day = $parsed?->format('Y-m-d');
                if (count($row) === count($headers) && $admission !== '' && ! $matchesBranch($admission)) {
                    $prefixMismatches++;
                    $firstMismatch ??= $number;

                    continue;
                }
                $error = match (true) {
                    count($row) !== count($headers) => 'Column count differs from the header.',
                    $admission === '' => 'Admission number is missing.',
                    !$day || $day > now()->toDateString() => 'Invalid admission date.',
                    isset($seen[$admission]) => 'Duplicate admission number in this file.',
                    default => null,
                };
                if ($error) {
                    if (count($errors) < 50) {
                        $errors[] = "CSV record {$number}: {$error}";
                    }
                    continue;
                }
                $seen[$admission] = true;
                $groups[$day][$admission] = $row;
            }
            if ($prefixMismatches > 0) {
                array_unshift($errors, "{$prefixMismatches} CSV record(s), starting at record {$firstMismatch}, do not match the admission number mapping for {$branchLabel} {$reportLabel} ({$prefix}). Check the selected branch and report type.");
            }
            ksort($groups);

            return [$type, $headers, $groups, $errors];
        } finally {
            fclose($stream);
        }
    }

    private function readDatedRows($stream, array $headers, array $keys, string $type): array
    {
        $headerError = match ($type) {
            'bill_items' => in_array(BillItemImport::CREATION_DATE_COLUMN, $keys, true)
                ? null : 'Use a Bill Item CSV with a Bill / Refund Creation Date Time column.',
            'cashier' => array_intersect(CashierCollectionImport::DATE_COLUMNS, $keys)
                ? null : 'Use a Cashier Collection CSV with a Receipt/Refund Date Time column.',
            'surgery' => in_array('surgery_name', $keys, true) && array_intersect(SurgeryImport::DATE_COLUMNS, $keys)
                ? null : 'Use a Surgery Detail CSV with a Surgery Name column and a surgery start or scheduled date column.',
        };
        if ($headerError !== null) {
            throw ValidationException::withMessages(['file' => [$headerError]]);
        }

        $groups = $errors = [];
        $number = 1;
        $today = now()->toDateString();
        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $number++;
            if ($number - 1 > config('imports.max_rows')) {
                $errors[] = 'CSV exceeds the configured row limit.';
                break;
            }
            if ($row === [null]) {
                continue;
            }
            $fields = count($row) === count($keys) ? array_combine($keys, $row) : null;
            if ($type === 'cashier' && $fields !== null
                && (float) ($fields['paid_amount'] ?? 0) == 0 && empty(CashierCollectionImport::receiptNumber($fields))) {
                continue;
            }
            $day = $fields === null ? null : match ($type) {
                'bill_items' => BillItemImport::reportDate($fields[BillItemImport::CREATION_DATE_COLUMN] ?? null),
                'cashier' => CashierCollectionImport::reportDate($fields),
                'surgery' => SurgeryImport::reportDate($fields),
            };
            $error = match (true) {
                $fields === null => 'Column count differs from the header.',
                ! $day || $day > $today => match ($type) {
                    'bill_items' => 'Invalid, missing or future Bill / Refund Creation Date Time.',
                    'cashier' => 'Invalid, missing or future Receipt/Refund Date Time.',
                    'surgery' => 'Invalid or missing surgery start or scheduled date.',
                },
                $type === 'bill_items' => $this->validateBillFields($fields),
                $type === 'surgery' && trim((string) ($fields['surgery_name'] ?? '')) === ''
                    && trim((string) ($fields['admission_no'] ?? '')) === '' => 'Surgery name or admission number is required.',
                default => null,
            };
            if ($error !== null) {
                if (count($errors) < 50) {
                    $errors[] = "CSV record {$number}: {$error}";
                }
                continue;
            }
            $groups[$day][] = $row;
        }
        ksort($groups);

        return [$type, $headers, $groups, $errors];
    }

    private function validateBillFields(array $fields): ?string
    {
        if (! array_filter(array_intersect_key($fields, array_flip(['uhid', 'bill_no', 'billno', 'bill_number'])), fn ($value) => ! empty(trim((string) $value)))) {
            return 'Bill number or UHID is required.';
        }

        $quantity = $fields['quantity'] ?? $fields['qty'] ?? '1';
        if (trim((string) $quantity) === '' && isset($fields['qty'])) {
            $quantity = $fields['qty'];
        }

        return BillItemImport::quantityError(trim((string) $quantity));
    }

    private function importDay(UploadedFile $source, array $headers, array $rows, string $day, Branch $branch, string $type, int $user, string $name): void
    {
        $path = tempnam(sys_get_temp_dir(), 'report-range-');
        abort_unless($path !== false, 500);
        try {
            $stream = fopen($path, 'wb');
            try {
                fputcsv($stream, $headers, ',', '"', '');
                foreach ($rows as $row) {
                    fputcsv($stream, $row, ',', '"', '');
                }
            } finally {
                fclose($stream);
            }
            $file = new UploadedFile($path, $source->getClientOriginalName(), 'text/csv', null, true);
            $history = DB::table('import_logs')->where('tenant_id', TenantContext::id())
                ->where('branch', $branch->value)->where('report_type', $type)->where('report_date', $day);
            $lastLog = (int) (clone $history)->max('id');
            $sourceKey = $type === 'bill_items' ? 'bill' : $type;
            $result = app(CsvProcessingService::class)->process($branch, $day, ...[
                $sourceKey.'File' => $file, 'userId' => $user, 'uploadedBy' => $name,
            ]);
            $log = $result['logs'][$sourceKey];
            if (!$log['success'] || $log['inserted'] !== count($rows)
                || !$history->where('id', '>', $lastLog)->where('status', 'success')->exists()) {
                $reason = $log['error_message'] ?? 'The expected records could not be imported.';
                throw ValidationException::withMessages(['file' => ["{$day}: {$reason} No dates were replaced."]]);
            }
        } finally {
            unlink($path);
        }
    }
}
