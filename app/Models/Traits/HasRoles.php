<?php

namespace App\Models\Traits;

use App\Models\Role;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Cache;

trait HasRoles
{
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')
            ->withPivot('assigned_by', 'assigned_at', 'expires_at');
    }

    /** @return string[] */
    protected function activeRolePermissions(): array
    {
        return $this->roles()
            ->where('roles.is_active', true)
            ->where(function ($query) {
                $query->whereNull('user_roles.expires_at')
                    ->orWhere('user_roles.expires_at', '>=', now());
            })
            ->where(fn ($q) => $q->whereNull('roles.tenant_id')->orWhere('roles.tenant_id', $this->tenant_id))
            ->with(['permissions' => fn ($q) => $q->where('permissions.is_active', true)->select('permissions.id', 'slug')])
            ->get()
            ->flatMap(fn ($role) => $role->permissions->pluck('slug'))
            ->filter(fn ($slug) => is_string($slug) && $slug !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Effective permissions. Legacy role strings and wildcard aliases are
     * deliberately ignored: authorization is explicit RBAC only.
     *
     * @return string[]
     */
    public function getAllPermissions(): array
    {
        $userId = (int) ($this->getKey() ?? 0);
        $tenantId = (int) ($this->tenant_id ?? 0);

        return Cache::remember(
            "user_permissions_{$tenantId}_{$userId}",
            300,
            fn () => array_values(array_unique(array_merge($this->activeRolePermissions(),
                $this->morphToMany(\App\Models\Permission::class, 'model', 'model_has_permissions')
                    ->where('permissions.is_active', true)->pluck('slug')->all()))),
        );
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->getAllPermissions(), true);
    }

    public function hasAnyPermission(string ...$permissions): bool
    {
        return collect($permissions)->contains(fn ($permission) => $this->hasPermission($permission));
    }

    public function clearPermissionCache(): void
    {
        $userId = (int) ($this->getKey() ?? 0);
        $tenantId = (int) ($this->tenant_id ?? 0);
        Cache::forget("user_permissions_{$tenantId}_{$userId}");
    }
}
