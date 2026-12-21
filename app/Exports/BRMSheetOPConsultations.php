<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

class BRMSheetOPConsultations implements FromArray, WithTitle, WithEvents, ShouldAutoSize
{
    public function __construct(
        private array  $data,         // [doc] = ['count'=>n, 'amount'=>x]
        private array  $specialities,
        private string $from,
        private string $to
    ) {}

    public function array(): array
    {
        $rows = [];

        // ── Row 1: header ────────────────────────────────────────────────────
        $rows[] = ['DOCTOR', 'SPECIALITY', 'OP Consultation', ''];

        // ── Row 2: sub-headers ───────────────────────────────────────────────
        $rows[] = ['', '', 'OP COUNT', 'NET AMOUNT'];

        // ── Data rows ────────────────────────────────────────────────────────
        $allDocs = array_keys($this->data);
        sort($allDocs);

        foreach ($allDocs as $doc) {
            $rows[] = [
                $doc,
                $this->specialities[$doc] ?? '',
                $this->data[$doc]['count']  ?? 0,
                round($this->data[$doc]['amount'] ?? 0, 2),
            ];
        }

        // ── Grand Total row ──────────────────────────────────────────────────
        $totalCount  = array_sum(array_column($this->data, 'count'));
        $totalAmount = array_sum(array_column($this->data, 'amount'));
        $rows[] = ['Grand Total', '', $totalCount, round($totalAmount, 2)];

        return $rows;
    }

    public function title(): string
    {
        return 'OP CONSULTATIONS';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet   = $event->sheet->getDelegate();

                // Merge "OP Consultation" header across C and D in row 1
                $sheet->mergeCells('C1:D1');

                BRMSheetStyle::apply($sheet, 'D', [1, 2]);
                $sheet->freezePane('A3');
            },
        ];
    }
}
