<?php

namespace App\Http\Requests;

use App\Services\MasterService;
use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MasterRequest extends FormRequest
{
    public function rules(): array
    {
        return self::forMaster($this->route('master'), $this->route('id'));
    }

    public static function forMaster(string $master, ?int $id = null): array
    {
        $model = new (MasterService::MODELS[$master]);
        $tenant = TenantContext::id();
        $code = MasterService::codeField($master);
        $unique = Rule::unique($model->getTable(), $code)->ignore($id);
        if (! in_array($master, ['roles', 'permissions'], true)) {
            $unique->where('tenant_id', $tenant);
        }
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            $code => ['required', 'string', 'max:'.($code === 'slug' ? 255 : 50), 'regex:/^[a-zA-Z0-9][a-zA-Z0-9_.-]*$/', $unique],
            'is_active' => ['required', 'boolean'],
        ];
        if ($master === 'hospitals') {
            $rules['timezone'] = ['nullable', 'timezone', 'max:255'];
            $rules['currency'] = ['nullable', 'string', 'regex:/^[A-Z]{3}$/'];
        } elseif ($master === 'branches') {
            $rules['key'][] = 'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/';
            $rules['key'][] = 'not_in:all';
            $rules['hospital_id'] = ['required', 'integer', Rule::exists('hospitals', 'id')->where('tenant_id', $tenant)];
            $rules['bed_count'] = ['sometimes', 'integer', 'min:0', 'max:2147483647'];
            foreach (['address', 'city', 'state'] as $field) {
                $rules[$field] = ['nullable', 'string', 'max:255'];
            }
            $rules['email'] = ['nullable', 'email', 'max:255'];
            $rules['contact_number'] = ['nullable', 'string', 'max:32', 'regex:/^[+0-9() .-]+$/'];
        } else {
            $rules['description'] = ['nullable', 'string', 'max:255'];
        }
        if ($master === 'sub-departments') {
            $rules['department_id'] = ['required', 'integer', Rule::exists('departments', 'id')->where('tenant_id', $tenant)];
        }
        if ($master === 'roles') {
            $rules['name'][] = Rule::unique('roles', 'name')->ignore($id);
            $rules += self::permissionRules();
        }
        if ($master === 'permissions') {
            $rules['module'] = ['required', 'string', 'max:255'];
            $rules['action'] = ['required', 'string', 'max:255'];
        }

        return $rules;
    }

    public static function permissionRules(): array
    {
        return ['permission_ids' => ['sometimes', 'array'], 'permission_ids.*' => ['integer', 'distinct', Rule::exists('permissions', 'id')]];
    }
}
