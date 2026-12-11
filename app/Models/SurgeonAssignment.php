<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurgeonAssignment extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'surgery_booking_id',
        'doctor_id',
        'assignment_role',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function surgeryBooking(): BelongsTo
    {
        return $this->belongsTo(SurgeryBooking::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }
}
