<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class PatientVisit extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'patient_id',
        'branch_id',
        'department_id',
        'specialty_id',
        'visit_type',
        'visit_no',
        'visit_datetime',
        'visit_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'visit_datetime' => 'datetime',
            'visit_date' => 'date',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function specialty(): BelongsTo
    {
        return $this->belongsTo(Specialty::class);
    }

    public function opVisit(): HasOne
    {
        return $this->hasOne(OpVisit::class);
    }

    public function ipAdmission(): HasOne
    {
        return $this->hasOne(IpAdmission::class);
    }

    public function emergencyVisit(): HasOne
    {
        return $this->hasOne(EmergencyVisit::class);
    }
}
