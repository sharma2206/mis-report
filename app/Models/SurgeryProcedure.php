<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SurgeryProcedure extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'surgery_booking_id',
        'procedure_name',
        'procedure_code',
        'specialty_id',
        'category',
        'surgery_type',
        'estimated_duration_min',
    ];

    protected function casts(): array
    {
        return [
            'estimated_duration_min' => 'decimal:2',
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

    public function specialty(): BelongsTo
    {
        return $this->belongsTo(Specialty::class);
    }
}
