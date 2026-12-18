<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Hospital;
use App\Models\Permission;
use App\Models\PermissionGroup;
use App\Models\Role;
use App\Models\SubDepartment;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MasterService
{
    public const MODELS = [
        'hospitals' => Hospital::class, 'branches' => Branch::class, 'departments' => Department::class, 'sub-departments' => SubDepartment::class,
        'roles' => Role::class, 'permissions' => Permission::class,
    ];

    public static function codeField(string $master): string
    {
        return match ($master) {
            'branches' => 'key', 'hospitals', 'permissions', 'roles' => 'slug', default => 'code',
        };
    }

    public function query(string $master): Builder
    {
        $query = self::MODELS[$master]::query();
        if ($master === 'hospitals') {
            $query->where('tenant_id', TenantContext::id())->withCount('branches');
        }
        if ($master === 'roles') {
            $query->with('permissions:id,name,slug,module,is_active');
        }
        if ($master === 'sub-departments') {
            $query->with('department:id,name');
        }
        if ($master === 'branches') {
            $query->with('hospital:id,name');
        }

        return $query;
    }

    public function listing(string $master, array $filters): Builder
    {
        $query = $this->query($master);
        $code = self::codeField($master);
        $search = $filters['search'] ?? '';
        if ($search !== '') {
            $query->where(fn ($q) => $q->where('name', 'like', "%$search%")->orWhere($code, 'like', "%$search%"));
        }
        foreach (['is_active', 'department_id', 'module', 'action', 'hospital_id'] as $field) {
            if (isset($filters[$field]) && in_array($field, $this->fields($master), true)) {
                $query->where($field, $filters[$field]);
            }
        }
        foreach (['created_from' => '>=', 'created_to' => '<='] as $field => $operator) {
            if (! empty($filters[$field])) {
                $query->whereDate('created_at', $operator, $filters[$field]);
            }
        }
        $sort = $filters['sort'] ?? 'name';

        $sortable = $this->fields($master);
        if ($master === 'hospitals') {
            $sortable[] = 'branches_count';
        }

        return $query->orderBy(in_array($sort, $sortable, true) && $sort !== 'permission_ids' ? $sort : 'name',
            ($filters['direction'] ?? '') === 'desc' ? 'desc' : 'asc')->orderBy('id');
    }

    public function fields(string $master): array
    {
        return array_merge([self::codeField($master), 'name'], match ($master) {
            'hospitals' => ['timezone', 'currency'],
            'branches' => ['hospital_id', 'bed_count', 'address', 'city', 'state', 'contact_number', 'email'],
            'sub-departments' => ['department_id', 'description'],
            'roles' => ['description', 'permission_ids'],
            'permissions' => ['module', 'action', 'description'],
            default => ['description'],
        }, ['is_active']);
    }

    public function options(string $master): array
    {
        return match ($master) {
            'branches' => ['hospitals' => Hospital::where('tenant_id', TenantContext::id())->orderBy('name')->get(['id', 'name'])],
            'sub-departments' => ['departments' => Department::orderBy('name')->get(['id', 'name'])],
            'roles' => ['permissions' => Permission::orderBy('module')->orderBy('name')->get(['id', 'name', 'module', 'slug', 'is_active'])],
            'permissions' => ['modules' => Permission::distinct()->orderBy('module')->pluck('module')],
            default => [],
        };
    }

    public function save(string $master, array $data, User $actor, ?int $id = null, bool $append = false): Model
    {
        try {
            return DB::transaction(function () use ($master, $data, $actor, $id, $append) {
                $record = $id ? $this->query($master)->lockForUpdate()->findOrFail($id) : new (self::MODELS[$master]);
                if ($id) {
                    $this->guardMutation($record, $actor);
                    if ($record instanceof Role && $record->is_system) {
                        foreach (['name', 'slug', 'is_active'] as $field) {
                            if (array_key_exists($field, $data) && $data[$field] != $record->$field) {
                                throw ValidationException::withMessages([$field => 'This system role field is protected.']);
                            }
                        }
                    }
                }
                if ($record instanceof Branch && $id && isset($data['key']) && $data['key'] !== $record->key) {
                    throw ValidationException::withMessages(['key' => 'The branch code is used in reports and cannot be changed.']);
                }
                if ($record instanceof Permission) {
                    if ($id && ! $record->created_by) {
                        foreach (['slug', 'module', 'action'] as $field) {
                            if (isset($data[$field]) && $data[$field] !== $record->$field) {
                                throw ValidationException::withMessages([$field => 'This identifier is used by application routes.']);
                            }
                        }
                    }
                    if (isset($data['module']) && (! $id || $record->module !== $data['module'])) {
                        $group = PermissionGroup::firstOrCreate(['slug' => Str::slug($data['module'], '_')], ['name' => $data['module']]);
                        $data['group_id'] = $group->id;
                    }
                }
                $ids = $data['permission_ids'] ?? null;
                unset($data['permission_ids']);
                $data['updated_by'] = $actor->id;
                if (! $id) {
                    $data['created_by'] = $actor->id;
                    if (! $record instanceof Permission) {
                        $data['tenant_id'] = TenantContext::id();
                    }
                }
                $record->forceFill($data)->save();
                if ($record instanceof Role && $ids !== null) {
                    $grants = Permission::whereKey($ids)->get();
                    $new = $grants->whereNotIn('id', $record->permissions()->pluck('permissions.id'));
                    abort_if($new->contains(fn ($p) => ! $p->is_active || (! $actor->hasPermission('system.admin') && ! $actor->hasPermission($p->slug))), 403, 'You may grant only active permissions you hold.');
                    $record->permissions()->syncWithPivotValues($ids, ['granted_by' => $actor->id], ! $append);
                }
                if ($id) {
                    $this->invalidate($record);
                }

                return $this->query($master)->findOrFail($record->id);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([self::codeField($master) => 'The code, role name, or module/action combination already exists.']);
        }
    }

    private function guardMutation(Model $record, User $actor): void
    {
        if ($record instanceof Role) {
            abort_if($record->is_system && $record->slug === 'system_administrator', 403, 'The System Administrator role is protected.');
            abort_if(! $record->tenant_id && ! $actor->isSystemAdmin(), 403, 'Shared roles require system administration access.');
            abort_if(! $actor->hasPermission('system.admin') && $record->permissions->where('is_active', true)->pluck('slug')->diff($actor->getAllPermissions())->isNotEmpty(), 403);
        }
    }

    private function invalidate(Model $record): void
    {
        if ($record instanceof Role || $record instanceof Permission) {
            $users = User::query();
            if ($record instanceof Role) {
                $users->whereHas('roles', fn ($q) => $q->where('roles.id', $record->id));
            } else {
                $users->where(fn ($query) => $query->whereIn('id', DB::table('user_roles')->join('role_permissions', 'role_permissions.role_id', '=', 'user_roles.role_id')
                    ->where('permission_id', $record->id)->select('user_id'))
                    ->orWhereIn('id', DB::table('model_has_permissions')->where('model_type', User::class)
                        ->where('permission_id', $record->id)->select('model_id')));
            }
            DB::afterCommit(fn () => $users->eachById(fn ($user) => $user->clearPermissionCache()));
        }
    }

    public function delete(string $master, int $id, User $actor): void
    {
        DB::transaction(function () use ($master, $id, $actor) {
            $record = $this->query($master)->lockForUpdate()->findOrFail($id);
            $this->guardMutation($record, $actor);
            abort_if($record instanceof Role && $record->is_system, 409, 'System roles cannot be deleted.');
            if ($record instanceof Permission && ! $record->created_by) {
                abort(409, 'Application permissions are used by routes and cannot be deleted.');
            }
            if ($this->inUse($master, $record)) {
                abort(409, $master === 'hospitals' ? 'This hospital has branches. Reassign or remove its branches before deleting it.' : 'This record is in use and cannot be deleted.');
            }
            $record->delete();
        });
    }

    private function inUse(string $master, Model $record): bool
    {
        if ($master === 'roles') {
            return $record->users()->exists() || $record->branches()->exists()
                || DB::table('users')->where('tenant_id', TenantContext::id())->where('role', $record->slug)->exists();
        }
        if ($master === 'permissions') {
            return DB::table('role_permissions')->join('roles', 'roles.id', '=', 'role_permissions.role_id')
                ->where('permission_id', $record->id)->whereNull('roles.deleted_at')->exists()
                || DB::table('model_has_permissions')->where('permission_id', $record->id)->exists();
        }
        if ($master === 'hospitals') {
            return $record->branches()->withoutGlobalScopes()->lockForUpdate()->first(['id']) !== null;
        }
        // Reporting imports store source codes and names alongside relational references.
        $columns = match ($master) {
            'branches' => ['branch_id', 'branch', 'branch_key'],
            'departments' => ['department_id', 'department', 'treating_department', 'user_department'],
            default => ['sub_department_id', 'sub_department', 'treating_sub_department'],
        };
        $matches = DB::table('information_schema.columns')->whereRaw('table_schema = database()')
            ->whereIn('column_name', $columns)->get(['table_name as tbl', 'column_name as col']);
        $tenantTables = DB::table('information_schema.columns')->whereRaw('table_schema = database()')
            ->where('column_name', 'tenant_id')->get(['table_name as tbl'])->pluck('tbl')->all();
        foreach ($matches as $match) {
            $values = str_ends_with($match->col, '_id') ? [$record->id] : [$record->name, $record->{self::codeField($master)}];
            $query = DB::table($match->tbl)->whereIn($match->col, $values);
            if (in_array($match->tbl, $tenantTables, true)) {
                $query->where('tenant_id', TenantContext::id());
            }
            if ($query->exists()) {
                return true;
            }
        }

        return false;
    }
}
