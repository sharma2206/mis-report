<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    use BelongsToTenant;

    protected $table = 'branches';

    protected $fillable = [
        'tenant_id',
        'hospital_id',
        'key',
        'name',
        'code',
        'bed_count',
        'city',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'bed_count' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function hospital(): BelongsTo
    {
        return $this->belongsTo(Hospital::class);
    }

    public function patientVisits(): HasMany
    {
        return $this->hasMany(PatientVisit::class);
    }

    public function beds(): HasMany
    {
        return $this->hasMany(Bed::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class);
    }
}
