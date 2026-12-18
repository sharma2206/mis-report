<?php

namespace App\Models;

use App\Models\Traits\BelongsToTenant;
use App\Models\Traits\HasLatestReportVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PatientRegistration extends Model
{
    use BelongsToTenant, HasLatestReportVersion, SoftDeletes;

    protected const REPORT_VERSION_KEY = 'uhid';
}
