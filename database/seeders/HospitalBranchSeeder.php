<?php

namespace Database\Seeders;

use App\Models\Hospital;
use App\Models\HospitalBranch;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

class HospitalBranchSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->where('slug', env('DEVELOPMENT_TENANT_SLUG', 'default'))->firstOrFail();
        $hospital = Hospital::updateOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => 'default'],
            ['name' => env('DEVELOPMENT_HOSPITAL_NAME', 'Development Hospital'), 'is_active' => true],
        );

        foreach ([
            ['key' => 'chromepet', 'name' => 'Chromepet', 'bed_count' => 75],
            ['key' => 'oragadam', 'name' => 'Oragadam', 'bed_count' => 14],
        ] as $branch) {
            HospitalBranch::withoutGlobalScopes()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'key' => $branch['key']],
                [...$branch, 'hospital_id' => $hospital->id, 'is_active' => true],
            );
        }
    }
}
