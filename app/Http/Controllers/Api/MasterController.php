<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterRequest;
use App\Services\MasterService;
use App\Services\MasterSpreadsheet;
use Illuminate\Http\Request;

class MasterController extends Controller
{
    public function __construct(private MasterService $masters) {}

    private function filters(Request $r): array
    {
        return $r->validate([
            'created_from' => 'nullable|date_format:Y-m-d', 'created_to' => 'nullable|date_format:Y-m-d',
            'search' => 'nullable|string|max:255', 'sort' => 'nullable|string|max:50',
            'direction' => 'nullable|in:asc,desc', 'is_active' => 'nullable|boolean',
            'department_id' => 'nullable|integer', 'hospital_id' => 'nullable|integer',
            'module' => 'nullable|string|max:255', 'action' => 'nullable|string|max:255',
            'per_page' => 'sometimes|integer|min:1|max:100', 'page' => 'sometimes|integer|min:1',
        ]);
    }

    public function index(Request $r)
    {
        $filters = $this->filters($r);

        return $this->masters->listing($r->route('master'), $filters)->paginate($filters['per_page'] ?? 20);
    }

    public function options(Request $r)
    {
        return response()->json($this->masters->options($r->route('master')));
    }

    public function show(Request $r)
    {
        return $this->masters->query($r->route('master'))->findOrFail($r->route('id'));
    }

    public function store(MasterRequest $r)
    {
        return response()->json($this->masters->save($r->route('master'), $r->validated(), $r->user()), 201);
    }

    public function update(MasterRequest $r)
    {
        return $this->masters->save($r->route('master'), $r->validated(), $r->user(), $r->route('id'));
    }

    public function status(Request $r)
    {
        return $this->masters->save($r->route('master'), $r->validate(['is_active' => 'required|boolean']), $r->user(), $r->route('id'));
    }

    public function assign(Request $r)
    {
        return $this->permissions($r, true);
    }

    public function sync(Request $r)
    {
        return $this->permissions($r, false);
    }

    private function permissions(Request $r, bool $append)
    {
        $data = $r->validate(['permission_ids' => 'present|array'] + MasterRequest::permissionRules());

        return $this->masters->save('roles', $data, $r->user(), $r->route('id'), $append);
    }

    public function destroy(Request $r)
    {
        $this->masters->delete($r->route('master'), $r->route('id'), $r->user());

        return response()->noContent();
    }

    public function export(Request $r, MasterSpreadsheet $sheet)
    {
        $r->validate(['format' => 'required|in:xlsx,csv']);

        return $sheet->download($r->route('master'), $this->filters($r), $r->input('format'));
    }

    public function preview(Request $r, MasterSpreadsheet $sheet)
    {
        return $this->upload($r, $sheet, false);
    }

    public function import(Request $r, MasterSpreadsheet $sheet)
    {
        return $this->upload($r, $sheet, true);
    }

    private function upload(Request $r, MasterSpreadsheet $sheet, bool $commit)
    {
        $r->validate(['file' => 'required|file|max:2048']);
        $result = $sheet->upload($r->route('master'), $r->file('file'), $r->user(), $commit);

        return response()->json($result, $commit && $result['invalid'] ? 422 : 200);
    }
}
