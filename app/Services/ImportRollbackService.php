<?php

namespace App\Services;

use App\Enums\Branch;
use App\Models\AuditLog;
use App\Models\ImportLog;
use App\Models\MisReport;
use App\Repositories\CachedMisRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ImportRollbackService
{
    public function __construct(private CsvProcessingService $csv) {}

    public function rollback(int $id, Request $request): string
    {
        $log = ImportLog::findOrFail($id);
        abort_unless(in_array($log->branch, $request->attributes->get('allowed_branches', []), true), 403, 'Access denied for this branch.');

        $branch = Branch::tryFrom($log->branch);
        $sources = array_filter(CsvProcessingService::SOURCE_TYPES, fn (array $types) => in_array($log->report_type, $types, true));
        $source = array_key_first($sources);
        abort_unless($branch && $source, 422, 'This import does not have a supported source.');

        $date = $log->report_date->toDateString();
        $lock = CsvProcessingService::sourceLockName($branch->value, $date, $source);
        abort_unless((int) DB::selectOne('SELECT GET_LOCK(?, 5) AS acquired', [$lock], false)->acquired === 1, 409, 'Another import is processing this date.');

        try {
            [$deleted, $restored] = DB::transaction(function () use ($id, $request, $branch, $date, $sources, $source) {
                $log = ImportLog::lockForUpdate()->findOrFail($id);
                abort_if($log->rolled_back_at, 422, 'This import has already been rolled back.');
                abort_unless($log->status === 'success', 409, 'Only successful imports can be rolled back.');

                $notes = json_decode($log->notes ?? '', true) ?? [];
                $append = ($notes['mode'] ?? null) === 'append';
                $updates = $source === 'ip' ? ($notes['discharge_updates'] ?? []) : [];
                abort_if($append && $log->rows_imported === 0 && ! $updates, 422, 'This import did not add or update any rows.');
                if ($append) {
                    foreach (array_reverse($updates) as $update) {
                        $query = DB::table('ip_admissions')->where('id', $update['id'])
                            ->where('tenant_id', $log->tenant_id)->where('branch', $branch->value)->whereNull('deleted_at');
                        foreach ($update['after'] as $field => $value) {
                            $query->where($field, $value);
                        }
                        abort_unless($query->update($update['before'] + ['updated_at' => now()]) === 1, 409,
                            'A discharge record has changed since this import.');
                    }
                    $deleted = $this->csv->deleteSourceForBranchDate($branch, $date, $log->report_type, $id);
                } else {
                    $superseded = ImportLog::withTrashed()->where('branch', $branch->value)->where('report_date', $date)
                        ->whereIn('report_type', $sources[$source])
                        ->where('id', '>', $id)
                        ->where(fn ($query) => $query->where('status', 'success')->orWhereNotNull('rolled_back_at'))
                        ->exists();
                    abort_if($superseded, 409, 'A newer import was recorded for this date.');
                    $deleted = $this->csv->deleteSourceForBranchDate($branch, $date, $log->report_type);
                }
                if (!in_array($source, ['lab', 'radiology', 'registration'], true)) {
                    MisReport::where('branch', $branch->value)->where('report_date', $date)->delete();
                }
                $log->update([
                    'rolled_back_at' => now(),
                    'rolled_back_by' => $request->user()->name,
                    'status' => 'rolled_back',
                ]);
                AuditLog::record('import_rollback', [
                    'import_log_id' => $id,
                    'branch' => $branch->value,
                    'date' => $date,
                    'source' => $log->report_type,
                    'rows_deleted' => $deleted,
                    'rows_restored' => count($updates),
                ], $branch->value, $date, $request);

                return [$deleted, count($updates)];
            });

            CachedMisRepository::bustFor($branch->value, $date);
            CachedAnalyticsService::bustForBranch($branch->value);
        } finally {
            DB::statement('SELECT RELEASE_LOCK(?)', [$lock]);
        }

        $message = "Rolled back {$deleted} {$log->report_type} rows for {$branch->value} on {$date}.";
        return $restored > 0 ? $message." Restored {$restored} discharge updates." : $message;
    }
}
