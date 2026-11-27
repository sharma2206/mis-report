<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmergencyVisit extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'patient_visit_id',
        'triage_category',
        'arrival_mode',
        'arrival_datetime',
    ];

    protected function casts(): array
    {
        return [
            'arrival_datetime' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function patientVisit(): BelongsTo
    {
        return $this->belongsTo(PatientVisit::class);
    }
}
