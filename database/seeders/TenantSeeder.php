<?php

namespace Database\Seeders;

use App\Models\Tenant;
use Illuminate\Database\Seeder;

class TenantSeeder extends Seeder
{
    public function run(): void
    {
        Tenant::updateOrCreate(
            ['slug' => env('DEVELOPMENT_TENANT_SLUG', 'default')],
            [
                'name' => env('DEVELOPMENT_TENANT_NAME', 'Development Hospital Group'),
                'timezone' => env('APP_TIMEZONE', 'Asia/Kolkata'),
                'currency' => 'INR',
                'date_format' => 'd-m-Y',
                'is_active' => true,
            ],
        );
    }
}
