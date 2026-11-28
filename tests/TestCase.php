<?php

namespace Tests;

use App\Models\Hospital;
use App\Models\HospitalBranch;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        // Check the effective connection before RefreshDatabase can run migrations.
        if ($app['db']->connection()->getDatabaseName() !== 'mis_reports_testing') {
            throw new \RuntimeException('The test suite requires the isolated mis_reports_testing database.');
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('tenants')) {
            return;
        }

        $tenant = Tenant::query()->firstOrCreate(
            ['slug' => 'default'],
            ['name' => 'Test Hospital Group', 'is_active' => true],
        );
        $hospital = Hospital::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => 'default'],
            ['name' => 'Test Hospital', 'is_active' => true],
        );
        foreach ([['chromepet', 75], ['oragadam', 14]] as [$key, $beds]) {
            HospitalBranch::withoutGlobalScopes()->firstOrCreate(
                ['tenant_id' => $tenant->id, 'key' => $key],
                ['hospital_id' => $hospital->id, 'name' => ucfirst($key), 'bed_count' => $beds, 'is_active' => true],
            );
        }
        TenantContext::set($tenant->id);
    }

    protected function tearDown(): void
    {
        TenantContext::forget();
        parent::tearDown();
    }
}
