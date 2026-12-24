<?php

namespace App\Jobs;

use App\Services\BusinessReview\BrmActionService;
use App\Services\BusinessReview\BusinessReviewOverviewService;
use App\Services\BusinessReview\ReportingReconciliationService;
use App\Services\BusinessReview\TargetAchievementService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ExportBusinessReview implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    public function __construct(public string $ticket, public string $section, public string $format, public array $scope) {}

    public function handle(BusinessReviewOverviewService $service): void
    {
        if (! Cache::has('brm-owner-'.$this->ticket)) {
            return;
        }
        $asRows = fn ($q) => $q->get()->map(fn ($row) => (array) $row)->all();
        if ($this->section === 'brm-actions') {
            $tables = ['Meeting actions' => $asRows(app(BrmActionService::class)->actions($this->scope)
                ->whereBetween('m.meeting_date', [$this->scope['from'], $this->scope['to']])->orderBy('a.due_date'))];
        } elseif ($this->section === 'reconciliation') {
            $tables = ['Presentation references' => $asRows(app(ReportingReconciliationService::class)->records($this->scope)
                ->select('*')->selectRaw('source_value - reference_value AS variance')->orderBy('period_from'))];
            $measures = $service->report('overview', $this->scope)['measures'];
            $tables['Live metrics'] = collect($measures)->map(fn ($v, $k) => ['metric' => $k, 'value' => $v, 'status' => $v === null ? 'Pending Source Data' : 'Not Verified'])->values()->all();
        } else {
            $report = $service->report($this->section, $this->scope);
            $tables = ['Summary' => collect($report['metrics'])->map(fn ($value, $name) => ['metric' => $name, 'value' => $value])->values()->all(),
                'Monthly' => $report['monthly'], 'Breakdown' => $report['groups'],
                'Audit inputs' => collect($report['inputs'])->map(fn ($value, $name) => ['metric' => $name, 'value' => $value])->values()->all()];
            if ($this->section === 'targets') {
                $tables['Target revisions'] = $asRows(app(TargetAchievementService::class)->history($this->scope));
            }
        }
        $title = ucfirst($this->section).' | '.$this->scope['from'].' - '.$this->scope['to'].' | '.implode(', ', $this->scope['branches']);
        if ($this->format === 'pdf') {
            $bytes = Pdf::loadView('exports.business_review', compact('title', 'tables'))->setPaper('a3', 'landscape')->output();
        } else {
            $book = new Spreadsheet;
            foreach ($tables as $name => $rows) {
                $sheet = $name === array_key_first($tables) ? $book->getActiveSheet() : $book->createSheet();
                $sheet->setTitle($name)->setCellValueExplicit('A1', $title, DataType::TYPE_STRING);
                if (! $rows) {
                    continue;
                }
                $columns = array_keys($rows[0]);
                $sheet->fromArray($columns, null, 'A2');
                foreach ($rows as $i => $row) {
                    foreach ($columns as $j => $column) {
                        $value = $row[$column] ?? 'Pending source verification';
                        $sheet->setCellValueExplicit([$j + 1, $i + 3], $value, is_int($value) || is_float($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                    }
                }
                $sheet->freezePane('A3');
            }
            $stream = fopen('php://temp', 'w+b');
            try {
                (new Xlsx($book))->save($stream);
                rewind($stream);
                $bytes = stream_get_contents($stream);
            } finally {
                fclose($stream);
                $book->disconnectWorksheets();
            }
        }
        Cache::put('brm-file-'.$this->ticket, 'v2:'.Crypt::encryptString($bytes), now()->addMinutes(15));
    }

    public function failed(?\Throwable $exception): void
    {
        Cache::put('brm-error-'.$this->ticket, true, now()->addMinutes(15));
    }
}
