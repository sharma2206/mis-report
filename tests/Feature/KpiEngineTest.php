<?php

namespace Tests\Feature;

use App\Models\BillItem;
use App\Models\KpiDefinition;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\KpiDefinitionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KpiEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(KpiDefinitionSeeder::class);
    }

    public function test_catalog_lists_the_seeded_revenue_kpi(): void
    {
        $admin = User::factory()->admin()->create();

        $codes = collect(
            $this->actingAs($admin)->getJson('/api/v1/kpis')->assertOk()->json('data')
        )->pluck('code');

        $this->assertTrue($codes->contains('NET_REVENUE'));
        $this->assertTrue($codes->contains('OCCUPANCY'));
    }

    public function test_net_revenue_includes_signed_bill_refunds(): void
    {
        $admin = User::factory()->admin()->create();
        $date = '2026-06-15';

        BillItem::factory()->forBranch('chromepet')->forDate($date)->create([
            'amount' => 2500,
            'discount_amount' => 0,
            'net_amount' => 2500,
            'status' => 'Sale',
            'patient_type' => 'OP',
        ]);
        BillItem::factory()->forBranch('chromepet')->forDate($date)->create([
            'amount' => -500,
            'discount_amount' => 0,
            'net_amount' => -500,
            'status' => 'Refund',
            'patient_type' => 'OP',
        ]);

        $this->actingAs($admin)
            ->getJson("/api/v1/kpis/NET_REVENUE?branch=chromepet&from={$date}")
            ->assertOk()
            ->assertJsonPath('data.code', 'NET_REVENUE')
            ->assertJsonPath('data.formula', 'Sum signed net_amount')
            ->assertJsonPath('data.value', 2000);
    }

    public function test_department_and_date_scope_on_kpi_values(): void
    {
        $user = User::factory()->create(['branch' => 'chromepet']);
        \App\Models\UserDepartment::create(['user_id' => $user->id, 'department' => 'Cardiology']);
        foreach (['Cardiology', 'Orthopedics'] as $department) {
            BillItem::factory()->sale()->forBranch('chromepet')->forDate('2026-01-01')
                ->create(['treating_department' => $department, 'net_amount' => 100]);
        }
        $url = '/api/v1/kpis/NET_REVENUE?branch=chromepet&from=2026-01-01';
        $this->actingAs($user)->getJson($url)->assertOk()->assertJsonPath('data.value', 100);
        $this->getJson($url.'&to=2025-12-31')->assertUnprocessable();
    }

    public function test_op_sales_use_distinct_visit_keys_with_uhid_fallback(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        foreach (['V1', 'V1', '', null] as $visit) {
            BillItem::factory()->sale()->forBranch('chromepet')->forDate('2026-01-01')
                ->create(['patient_type' => 'OP', 'uhid' => 'U1', 'visit_id' => $visit]);
        }
        $this->assertSame(2, app(\App\Services\DashboardKpiService::class)->calculateOpCount('chromepet', '2026-01-01'));
    }

    public function test_scheduled_reports_require_active_tenant(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        Tenant::query()->update(['is_active' => false]);
        $this->artisan('mis:send-report all daily')->assertFailed();
        $this->artisan('brm:send-report all weekly')->assertFailed();
        \Illuminate\Support\Facades\Queue::assertNothingPushed();
    }

    public function test_another_tenant_does_not_see_the_default_catalog(): void
    {
        $other = Tenant::create([
            'name' => 'Other Hospital Group',
            'slug' => 'other-kpi',
            'is_active' => true,
        ]);
        $user = User::factory()->admin()->create(['tenant_id' => $other->id]);

        $this->actingAs($user)
            ->getJson('/api/v1/kpis')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->assertTrue(KpiDefinition::withoutGlobalScope('tenant')->where('code', 'NET_REVENUE')->exists());
    }
}
