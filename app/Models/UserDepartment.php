<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserDepartment extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'tenant_id', 'department_id', 'department', 'assigned_by', 'assigned_at', 'expires_at'];

    protected static function booted(): void
    {
        static::creating(function (self $assignment): void {
            $assignment->tenant_id ??= User::query()->findOrFail($assignment->user_id)->tenant_id;
            $assignment->department_id ??= Department::query()
                ->where('tenant_id', $assignment->tenant_id)
                ->where('code', $assignment->department)
                ->value('id');
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
