<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserBranch extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'tenant_id', 'branch_id', 'branch', 'assigned_by', 'assigned_at', 'expires_at'];

    protected static function booted(): void
    {
        static::creating(function (self $assignment): void {
            $user = User::query()->findOrFail($assignment->user_id);
            $assignment->tenant_id ??= $user->tenant_id;
            $assignment->branch_id ??= HospitalBranch::withoutGlobalScopes()
                ->where('tenant_id', $assignment->tenant_id)
                ->where('key', $assignment->branch)
                ->value('id');
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
