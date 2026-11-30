<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Hospital;
use App\Models\HospitalBranch;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BranchController extends Controller
{
    public function index()
    {
        return response()->json([
            'data' => $this->branches()->orderBy('name')->get(),
            'hospitals' => Hospital::where('tenant_id', TenantContext::id())->orderBy('name')->get(['id', 'name', 'is_active']),
        ]);
    }

    public function store(Request $request)
    {
        $branch = $this->change($request);

        return response()->json(['data' => $branch], 201);
    }

    public function update(Request $request, int $id)
    {
        return response()->json(['data' => $this->change($request, $id)]);
    }

    public function destroy(int $id)
    {
        $branch = $this->branches()->findOrFail($id);
        $branch->update(['is_active' => false]);

        return response()->noContent();
    }

    private function branches()
    {
        return HospitalBranch::where('tenant_id', TenantContext::id());
    }

    private function change(Request $request, ?int $id = null): HospitalBranch
    {
        $tenant = TenantContext::id();
        $branch = $id === null ? null : $this->branches()->findOrFail($id);
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'bed_count' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'is_active' => ['required', 'boolean'],
            'hospital_id' => ['required', 'integer', Rule::exists('hospitals', 'id')->where('tenant_id', $tenant)],
            'key' => $branch ? ['prohibited'] : [
                'required', 'string', 'max:50', 'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/', 'not_in:all',
                Rule::unique('branches', 'key')->where('tenant_id', $tenant),
            ],
        ];
        $data = $request->validate($rules);
        if ($branch) {
            unset($data['key']);
            $branch->update($data);

            return $branch;
        }

        try {
            return HospitalBranch::create($data + ['tenant_id' => $tenant]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['key' => 'This branch key is already in use.']);
        }
    }
}
