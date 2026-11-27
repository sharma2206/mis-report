<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurgeryStatusHistory extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'surgery_booking_id',
        'status',
        'notes',
        'status_at',
    ];

    protected function casts(): array
    {
        return [
            'status_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function surgeryBooking(): BelongsTo
    {
        return $this->belongsTo(SurgeryBooking::class);
    }
}
