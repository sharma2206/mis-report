<?php

namespace App\Services;

use App\Enums\Branch;
use App\Imports\BillItemImport;
use App\Models\ImportLog;
use App\Repositories\CachedMisRepository;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;
use PhpOffice\PhpSpreadsheet\Reader\Csv;

class BillItemCsvImport
{
    private const MATCH_COLUMNS = [
        'bill_no', 'uhid', 'visit_id', 'service_item_code', 'service_item_name',
        'status', 'amount', 'discount_amount', 'net_amount', 'quantity',
    ];

    public function handle(UploadedFile $file, Branch $branch, ?int $user, ?string $name, ?string $approval = null, ?string $singleDate = null): array
    {
        $tenant = TenantContext::id();
        abort_unless($tenant, 403);
        $started = microtime(true);
        $identity = [$tenant, $user, $branch->value, 'bill_items', hash_file('sha256', $file->getRealPath())];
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

        $spool = tmpfile();
        abort_if($spool === false, 500, 'Could not prepare bill item import.');
        $locks = [];
        try {
            $offsets = $this->read($file, new BillItemImport($branch, $singleDate), $spool, $singleDate !== null);
            $confirm = $approved !== null || $singleDate !== null;
            if ($confirm) {
                foreach (array_keys($offsets) as $day) {
                    $lock = CsvProcessingService::sourceLockName($branch->value, $day, 'bill');
                    abort_unless((int) DB::selectOne('SELECT GET_LOCK(?, 5) AS acquired', [$lock], false)->acquired === 1,
                        409, 'Another import is processing this date.');
                    $locks[] = $lock;
                }
            }

            $process = function () use ($offsets, $spool, $tenant, $branch, $file, $user, $name, $confirm, $approved, $started) {
                $days = $snapshots = [];
                foreach ($offsets as $day => $rows) {
                    [$impact, $snapshot] = $this->processDay($spool, $rows, $tenant, $branch, $day, $file, $user, $name,
                        $confirm, $approved[$day] ?? null, $started);
                    $days[] = $impact;
                    $snapshots[$day] = $snapshot;
                }

                return [$days, $snapshots];
            };
            [$days, $snapshots] = $confirm ? DB::transaction($process) : $process();
            if ($confirm) {
                foreach ($days as $day) {
                    if ($day['new'] > 0) {
                        CachedMisRepository::bustFor($branch->value, $day['date']);
                    }
                }
                if (array_sum(array_column($days, 'new')) > 0) {
                    CachedAnalyticsService::bustForBranch($branch->value);
                }
            }

            return [
                'success' => true, 'branch' => $branch->value, 'type' => 'bill_items', 'days' => $days,
                ...($confirm ? [] : ['approval' => Crypt::encryptString(json_encode(
                    [$identity, $snapshots, now()->addMinutes(15)->timestamp], JSON_THROW_ON_ERROR
                ))]),
            ];
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['file' => [$e->getMessage()]]);
        } catch (\Illuminate\Database\QueryException $e) {
            Log::error('Bill item import failed', ['branch' => $branch->value, 'error_code' => $e->getCode()]);
            throw ValidationException::withMessages(['file' => ['Database validation failed while importing bill items.']]);
        } finally {
            foreach (array_reverse($locks) as $lock) {
                DB::selectOne('SELECT RELEASE_LOCK(?)', [$lock], false);
            }
            fclose($spool);
        }
    }

    private function read(UploadedFile $file, BillItemImport $mapper, $spool, bool $singleDay): array
    {
        $input = fopen($file->getRealPath(), 'rb');
        abort_if($input === false, 500, 'Could not read the bill item CSV.');
        try {
            $encoding = $singleDay ? config('excel.imports.csv.input_encoding', Csv::GUESS_ENCODING) : 'UTF-8';
            if ($encoding === Csv::GUESS_ENCODING) {
                $encoding = Csv::guessEncoding($file->getRealPath());
            }
            if ($encoding !== 'UTF-8' && ! stream_filter_append($input, "convert.iconv.{$encoding}/UTF-8", STREAM_FILTER_READ)) {
                throw new \DomainException('The bill item CSV encoding could not be read.');
            }
            [$keys, $delimiter, $enclosure, $escape] = $this->readHeader($input, $singleDay);
            $width = count($keys);
            $offsets = [];
            $today = now()->toDateString();
            $number = 1;
            while (($row = fgetcsv($input, 0, $delimiter, $enclosure, $escape)) !== false) {
                if (++$number - 1 > config('imports.max_rows')) {
                    throw new \DomainException('CSV exceeds the configured row limit.');
                }
                if ($row === [null]) {
                    continue;
                }
                if (count($row) < $width || array_filter(array_slice($row, $width), fn ($value) => trim((string) $value) !== '')) {
                    throw new \DomainException("CSV row {$number}: Column count differs from the header.");
                }
                $fields = array_combine($keys, array_slice($row, 0, $width));
                $item = $mapper->mapRow($fields, $number);
                if ($item === null) {
                    if ($singleDay || ! array_filter($row, fn ($value) => trim((string) $value) !== '')) {
                        continue;
                    }
                    throw new \DomainException("CSV row {$number}: Bill number or UHID is required.");
                }
                $day = $item['bill_date'];
                if ($day > $today) {
                    throw new \DomainException("CSV row {$number}: Bill / Refund Creation Date Time is in the future.");
                }
                $requestId = trim((string) ($fields['service_request_id'] ?? ''));
                $refundNo = trim((string) ($fields['refund_receipt_no'] ?? ''));
                $item['source_line_key'] = $requestId === '' && $refundNo === '' ? null
                    : hash('sha256', serialize([$requestId, $refundNo]));
                $offsets[$day][$item['source_line_key'] === null ? 1 : 0][] = ftell($spool);
                try {
                    $record = json_encode($item, JSON_THROW_ON_ERROR)."\n";
                } catch (\JsonException $e) {
                    throw new \DomainException("CSV row {$number}: Could not read a value. Export the CSV in UTF-8 and try again.", previous: $e);
                }
                if (fwrite($spool, $record) !== strlen($record)) {
                    throw new \RuntimeException('Could not prepare bill item records.');
                }
            }
            if ($offsets === []) {
                throw new \DomainException('No importable bill item records found.');
            }
            ksort($offsets);

            return $offsets;
        } finally {
            fclose($input);
        }
    }

    private function readHeader($input, bool $singleDay): array
    {
        $header = preg_replace('/^\xEF\xBB\xBF/', '', (string) fgets($input));
        $delimiter = $singleDay ? config('excel.imports.csv.delimiter') : null;
        $enclosure = $singleDay ? config('excel.imports.csv.enclosure', '"') : '"';
        $escape = $singleDay ? config('excel.imports.csv.escape_character', '') : '';
        if (preg_match('/^sep=(.)\s*$/i', $header, $matches)) {
            $delimiter = $matches[1];
            $header = (string) fgets($input);
        }
        foreach ($delimiter === null ? [',', ';', "\t", '|', ':', ' ', '~'] : [$delimiter] as $candidate) {
            $keys = HeadingRowFormatter::format(str_getcsv(rtrim($header, "\r\n"), $candidate, $enclosure, $escape));
            if (in_array(BillItemImport::CREATION_DATE_COLUMN, $keys, true)) {
                return [$keys, $candidate, $enclosure, $escape];
            }
        }

        throw new \DomainException('Use a Bill Item CSV with a Bill / Refund Creation Date Time column.');
    }

    private function processDay($spool, array $offsets, int $tenant, Branch $branch, string $day, UploadedFile $file,
        ?int $user, ?string $name, bool $confirm, ?string $approved, float $started): array
    {
        $identified = $legacy = $remaining = [];
        $hash = hash_init('sha256');
        $existing = 0;
        $stored = DB::table('bill_items')->where('tenant_id', $tenant)->where('branch', $branch->value)
            ->where('bill_date', $day)->whereNull('deleted_at')->useWritePdo()
            ->select('id', 'source_line_key', ...self::MATCH_COLUMNS)->lazyById(1000);
        foreach ($stored as $row) {
            $signature = $this->signature((array) $row);
            $remaining[$signature] = ($remaining[$signature] ?? 0) + 1;
            if ($row->source_line_key === null) {
                $legacy[$signature] = ($legacy[$signature] ?? 0) + 1;
            } else {
                $key = $signature.$row->source_line_key;
                $identified[$key] = ($identified[$key] ?? 0) + 1;
            }
            hash_update($hash, serialize([$row->id, $row->source_line_key, $signature]));
            $existing++;
        }
        $snapshot = hash_final($hash);
        abort_if($approved !== null && $approved !== $snapshot, 409, 'Existing bill items changed. Generate a new preview.');

        $incoming = count($offsets[0] ?? []) + count($offsets[1] ?? []);
        $new = 0;
        $batch = [];
        $timestamp = now();
        // Match identified rows first so rows without an identifier cannot consume their matches.
        foreach ([0, 1] as $group) {
            foreach ($offsets[$group] ?? [] as $offset) {
                fseek($spool, $offset);
                $item = json_decode(fgets($spool), true, 512, JSON_THROW_ON_ERROR);
                $signature = $this->signature($item);
                $key = $signature.$item['source_line_key'];
                if ($group === 0 && ($identified[$key] ?? 0) > 0) {
                    $identified[$key]--;
                    $remaining[$signature]--;
                    continue;
                }
                if (($group === 0 ? ($legacy[$signature] ?? 0) : ($remaining[$signature] ?? 0)) > 0) {
                    if ($group === 0) {
                        $legacy[$signature]--;
                    }
                    $remaining[$signature]--;
                    continue;
                }
                $new++;
                if ($confirm) {
                    $batch[] = $item;
                    if (count($batch) === 500) {
                        $log ??= $this->createLog($file, $branch, $day, $user, $name);
                        $this->insert($batch, $log->id, $timestamp);
                        $batch = [];
                    }
                }
            }
        }
        if ($confirm) {
            $log ??= $this->createLog($file, $branch, $day, $user, $name);
            if ($batch !== []) {
                $this->insert($batch, $log->id, $timestamp);
            }
            $log->update([
                'rows_imported' => $new, 'rows_skipped' => $incoming - $new,
                'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            ]);
        }

        return [[
            'date' => $day, 'incoming' => $incoming, 'existing' => $existing,
            'new' => $new, 'duplicates' => $incoming - $new, 'replace' => 0, 'errors' => [],
        ], $snapshot];
    }

    private function signature(array $item): string
    {
        $values = array_map(fn ($column) => match ($column) {
            'amount', 'discount_amount', 'net_amount' => number_format((float) $item[$column], 2, '.', ''),
            'quantity' => (int) $item[$column],
            'status' => match (strtolower(trim((string) $item[$column]))) {
                'refund', 'refunded' => 'refund',
                'cancel', 'cancelled', 'canceled' => 'cancelled',
                default => 'sale',
            },
            default => mb_strtolower(trim((string) $item[$column])),
        }, self::MATCH_COLUMNS);

        return hash('sha256', serialize($values));
    }

    private function createLog(UploadedFile $file, Branch $branch, string $day, ?int $user, ?string $name): ImportLog
    {
        return ImportLog::create([
            'branch' => $branch->value, 'report_type' => 'bill_items', 'report_date' => $day,
            'period_from' => $day, 'period_to' => $day, 'files_uploaded' => ['bill_items'],
            'uploaded_by' => $name ?? 'system', 'user_id' => $user, 'status' => 'success',
            'notes' => json_encode(['file_name' => $file->getClientOriginalName(), 'mode' => 'append'], JSON_INVALID_UTF8_SUBSTITUTE),
        ]);
    }

    private function insert(array $batch, int $log, mixed $timestamp): void
    {
        DB::table('bill_items')->insert(TenantContext::stamp(array_map(fn ($item) => [
            ...$item, 'import_log_id' => $log, 'created_at' => $timestamp, 'updated_at' => $timestamp,
        ], $batch)));
    }
}
