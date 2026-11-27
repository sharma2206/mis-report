<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SurgeryBooking extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'patient_id',
        'patient_visit_id',
        'booking_no',
        'surgery_date',
        'scheduled_datetime',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'surgery_date' => 'date',
            'scheduled_datetime' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function patientVisit(): BelongsTo
    {
        return $this->belongsTo(PatientVisit::class);
    }

    public function procedures(): HasMany
    {
        return $this->hasMany(SurgeryProcedure::class);
    }

    public function surgeonAssignments(): HasMany
    {
        return $this->hasMany(SurgeonAssignment::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(SurgeryStatusHistory::class);
    }
}
