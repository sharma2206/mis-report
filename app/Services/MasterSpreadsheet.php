<?php

namespace App\Services;

use App\Http\Requests\MasterRequest;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use ZipArchive;

class MasterSpreadsheet
{
    public function __construct(private MasterService $masters) {}

    public function download(string $master, array $filters, string $format)
    {
        $fields = $this->masters->fields($master);
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->fromArray($fields);
        $row = 2;
        foreach ($this->masters->listing($master, $filters)->lazy(500) as $record) {
            foreach ($fields as $index => $field) {
                $value = match ($field) {
                    'permission_ids' => $record->permissions->pluck('id')->implode('|'),
                    'is_active' => (int) $record->is_active,
                    default => $record->$field,
                };
                if ($format === 'csv' && $this->needsCsvPrefix((string) $value)) {
                    $value = "'".$value;
                }
                $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($index + 1).$row, (string) $value, DataType::TYPE_STRING);
            }
            $row++;
        }
        $writer = $format === 'csv' ? new Csv($book) : new Xlsx($book);

        return response()->streamDownload(fn () => $writer->save('php://output'), "$master.$format");
    }

    private function needsCsvPrefix(string $value): bool
    {
        return str_starts_with($value, "'") || preg_match('/^\s*[=+@\-\t\r]/', $value) === 1;
    }

    public function upload(string $master, UploadedFile $file, User $actor, bool $commit): array
    {
        $type = strtolower($file->getClientOriginalExtension());
        if (! in_array($type, ['xlsx', 'csv'], true)) {
            throw ValidationException::withMessages(['file' => 'Choose an XLSX or CSV file.']);
        }
        $path = $file->getRealPath();
        try {
            if ($type === 'xlsx') {
                $zip = new ZipArchive;
                if ($zip->open($path) !== true) {
                    throw new \RuntimeException;
                }
                $bytes = 0;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $bytes += $zip->statIndex($i)['size'];
                }
                $zip->close();
                if ($bytes > 16000000) {
                    throw new \RuntimeException;
                }
            }
            $reader = IOFactory::createReader($type === 'csv' ? 'Csv' : 'Xlsx');
            $info = $reader->listWorksheetInfo($path);
            if (count($info) !== 1 || $info[0]['totalRows'] > 1001 || $info[0]['totalColumns'] > 24) {
                throw new \RuntimeException;
            }
            $reader->setReadDataOnly(true);
            $rows = $reader->load($path)->getActiveSheet()->toArray(null, false, false);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => 'Use one readable worksheet with up to 1,000 records and 24 columns.']);
        }
        $fields = $this->masters->fields($master);
        $header = array_map(fn ($s) => trim((string) $s, "\xEF\xBB\xBF \t"), array_shift($rows) ?? []);
        if (! $header || array_diff($header, $fields) || count(array_unique($header)) !== count($header)) {
            throw ValidationException::withMessages(['file' => 'Use the column headers from the master export: '.implode(', ', $fields)]);
        }
        $preview = [];
        $seen = [];
        $invalid = 0;
        foreach ($rows as $i => $cells) {
            if (! array_filter($cells, fn ($cell) => $cell !== null && $cell !== '')) {
                continue;
            }
            $data = array_combine($header, $cells);
            foreach ($data as $key => $value) {
                if ($value !== null) {
                    $value = (string) $value;
                    if ($type === 'csv' && str_starts_with($value, "'") && $this->needsCsvPrefix(substr($value, 1))) {
                        $value = substr($value, 1);
                    }
                    $data[$key] = trim($value);
                }
            }
            if (isset($data['permission_ids'])) {
                $data['permission_ids'] = $data['permission_ids'] === '' ? [] : explode('|', $data['permission_ids']);
            } else {
                unset($data['permission_ids']);
            }
            $validator = Validator::make($data, MasterRequest::forMaster($master));
            $errors = $validator->errors()->all();
            $unique = ['code' => $data[MasterService::codeField($master)] ?? ''];
            if ($master === 'roles') {
                $unique['name'] = $data['name'] ?? '';
                if (Permission::whereKey($data['permission_ids'] ?? [])->get()->contains(fn ($p) => ! $p->is_active || (! $actor->hasPermission('system.admin') && ! $actor->hasPermission($p->slug)))) {
                    $errors[] = 'You may grant only active permissions you hold.';
                }
            }
            if ($master === 'permissions') {
                $unique['module/action'] = ($data['module'] ?? '').'/'.($data['action'] ?? '');
                if (Permission::where('module', $data['module'] ?? '')->where('action', $data['action'] ?? '')->exists()) {
                    $errors[] = 'This module/action already exists.';
                }
            }
            foreach ($unique as $field => $value) {
                $key = $field.':'.mb_strtolower($value);
                if (isset($seen[$key])) {
                    $errors[] = "Duplicate $field from row ".$seen[$key].'.';
                }
                $seen[$key] = $i + 2;
            }
            $invalid += (int) ! empty($errors);
            $preview[] = ['row' => $i + 2, 'data' => $data, 'errors' => $errors];
        }
        if (! $preview) {
            throw ValidationException::withMessages(['file' => 'The file contains no records.']);
        }
        if ($commit && ! $invalid) {
            DB::transaction(function () use ($preview, $master, $actor) {
                foreach ($preview as $row) {
                    $this->masters->save($master, $row['data'], $actor);
                }
            });
        }

        return ['rows' => $preview, 'invalid' => $invalid, 'imported' => $commit && ! $invalid ? count($preview) : 0];
    }
}
