<?php

namespace App\Models;

use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoleBranch extends Model
{
    public $timestamps = false;

    protected $fillable = ['role_id', 'tenant_id', 'branch_id', 'branch'];

    protected static function booted(): void
    {
        static::creating(function (self $assignment): void {
            $role = Role::query()->findOrFail($assignment->role_id);
            $assignment->tenant_id ??= $role->tenant_id ?? TenantContext::resolveId();
            $assignment->branch_id ??= HospitalBranch::withoutGlobalScopes()
                ->where('tenant_id', $assignment->tenant_id)
                ->where('key', $assignment->branch)
                ->value('id');
        });
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
