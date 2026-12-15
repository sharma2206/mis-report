<?php

namespace App\Exports;

use App\Services\BrmService;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class BRMExport extends DefaultValueBinder implements WithCustomValueBinder, WithMultipleSheets
{
    public function __construct(
        private string $branch,
        private string $from,
        private string $to,
        private ?bool $ibr = null,
    ) {}

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value) && str_starts_with($value, '=')) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function sheets(): array
    {
        $data = app(BrmService::class)->buildBrmData($this->branch, $this->from, $this->to, $this->ibr);

        $admissionSheet = new BRMSheetERIP(
            $data['erip'], $data['eripSpecialities'],
            $data['erCols'], $data['ipCols'],
            $data['erCounts'], $data['ipCounts'],
            $this->from, $this->to, $this->ibr === true
        );

        if ($this->ibr === true) {
            return [$admissionSheet];
        }

        return [
            $admissionSheet,
            new BRMSheetOPServices(
                $data['opServices'], $data['specialities'],
                $data['opCols'], $this->from, $this->to
            ),
            new BRMSheetOPConsultations(
                $data['opConsult'], $data['specialities'],
                $this->from, $this->to
            ),
        ];
    }
}
