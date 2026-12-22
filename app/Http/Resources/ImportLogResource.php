<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ImportLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $notes = is_array($this->notes) ? $this->notes : json_decode($this->notes ?? '', true);

        return [
            'id'             => $this->id,
            'branch'         => $this->branch,
            'report_type'    => $this->report_type,
            'report_date'    => $this->report_date?->toDateString(),
            'period_from'    => $this->period_from?->toDateString(),
            'period_to'      => $this->period_to?->toDateString(),
            'uploaded_by'    => $this->uploaded_by,
            'files_uploaded' => $this->files_uploaded ?? [],
            'file_name'      => $notes['file_name'] ?? null,
            'mode'           => $notes['mode'] ?? null,
            'rows_imported'  => (int) $this->rows_imported,
            'rows_updated'   => (int) ($notes['rows_updated'] ?? 0),
            'rows_skipped'   => (int) $this->rows_skipped,
            'rows_errored'   => (int) $this->rows_errored,
            'status'         => $this->status,
            'duration_ms'    => $this->duration_ms,
            'rolled_back_at' => $this->rolled_back_at?->toISOString(),
            'rolled_back_by' => $this->rolled_back_by,
            'created_at'     => $this->created_at?->toISOString(),
        ];
    }
}
