<?php

namespace App\Models;

use Spatie\Permission\Models\Role as Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Role extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'slug',
        'guard_name',
        'description',
        'type',
        'is_system',
        'is_active',
        'color',
        'icon',
        'metadata',
        'created_by',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function ($query) {
            $tenant = \App\Support\TenantContext::id();
            if ($tenant !== null) {
                $query->where(fn ($q) => $q->whereNull('roles.tenant_id')->orWhere('roles.tenant_id', $tenant));
            }
        });
    }

    public static function validateAssignmentIds(array $ids): void
    {
        if (static::whereKey($ids)->count() !== count(array_unique($ids))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['role_ids' => 'Choose roles available in this tenant.']);
        }
    }

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'metadata' => 'array',
        ];
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions')
            ->withPivot('granted_by', 'granted_at');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_roles')
            ->withPivot('assigned_by', 'assigned_at', 'expires_at');
    }

    public function branches(): HasMany
    {
        return $this->hasMany(RoleBranch::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function getBranchListAttribute(): array
    {
        return $this->branches->pluck('branch')->toArray();
    }

    public function getUserCountAttribute(): int
    {
        return $this->users()->count();
    }

    public function getPermissionCountAttribute(): int
    {
        return $this->permissions()->count();
    }
}
