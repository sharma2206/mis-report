<?php

namespace App\Exports;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class BRMSheetStyle
{
    public static function apply(Worksheet $sheet, string $lastColumn, array $verticalHeaders, array $subtotalColumns = []): void
    {
        $lastRow = $sheet->getHighestRow();
        $sheet->getStyle("A1:{$lastColumn}{$lastRow}")->applyFromArray([
            'font' => ['name' => 'Calibri', 'size' => 11, 'color' => ['rgb' => '000000']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]],
        ]);

        $highlight = [
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9E2F3']],
        ];
        $sheet->getStyle("A1:{$lastColumn}2")->applyFromArray($highlight);
        foreach ($verticalHeaders as $index) {
            $column = Coordinate::stringFromColumnIndex($index);
            $sheet->mergeCells("{$column}1:{$column}2");
        }

        foreach ($subtotalColumns as $index) {
            $column = Coordinate::stringFromColumnIndex($index);
            $sheet->getStyle("{$column}1:{$column}{$lastRow}")->getFill()
                ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9D9D9');
        }

        if ($lastRow > 3) {
            $sheet->getStyle('A3:B'.($lastRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle('B3:B'.($lastRow - 1))->getAlignment()->setIndent(1);
        }
        $sheet->mergeCells("A{$lastRow}:B{$lastRow}");
        $sheet->getStyle("A{$lastRow}:{$lastColumn}{$lastRow}")->applyFromArray($highlight);

        foreach ($sheet->getMergeCells() as $range) {
            $sheet->getStyle($range)->applyFromArray([
                'borders' => ['inside' => ['borderStyle' => Border::BORDER_NONE],
                    'outline' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]],
            ]);
        }
        $sheet->getRowDimension(1)->setRowHeight(22);
        $sheet->getRowDimension(2)->setRowHeight(26);
        $sheet->getColumnDimension('A')->setAutoSize(true);
        $sheet->getColumnDimension('B')->setAutoSize(true);
    }
}
