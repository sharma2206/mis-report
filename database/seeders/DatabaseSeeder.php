<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            TenantSeeder::class,
            HospitalBranchSeeder::class,
            KpiDefinitionSeeder::class,
            RbacSeeder::class,
            DevelopmentAdminSeeder::class,
            BusinessReviewUserSeeder::class,
        ]);
    }
}
