<?php

namespace Tests\Feature;

use App\Models\BillItem;
use App\Models\LabOrder;
use App\Models\PatientRegistration;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationDiagnosticAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_cohort_uses_latest_active_version_and_scoped_billing(): void
    {
        $admin = User::factory()->admin()->create();
        $other = Tenant::create(['name' => 'Other hospital', 'slug' => 'other', 'is_active' => true]);

        $base = [
            'tenant_id' => $admin->tenant_id, 'branch' => 'chromepet', 'uhid' => 'P-1',
            'registration_date' => '2026-01-02', 'registered_at' => '2026-01-02 10:00:00',
            'import_log_id' => 1, 'fingerprint' => str_repeat('a', 64), 'gender' => 'Female',
            'status' => 'Active', 'lead_source' => 'SELF', 'department' => 'Front Office',
        ];
        PatientRegistration::forceCreate($base);
        PatientRegistration::forceCreate(array_replace($base, ['fingerprint' => str_repeat('b', 64), 'status' => 'Deactivated']));
        PatientRegistration::forceCreate(array_replace($base, ['fingerprint' => str_repeat('c', 64), 'status' => 'Active']))->delete();
        PatientRegistration::forceCreate(array_replace($base, ['tenant_id' => $other->id, 'status' => 'Active']));
        PatientRegistration::forceCreate(array_replace($base, ['branch' => 'oragadam', 'status' => 'Active']));

        $billing = ['tenant_id' => $admin->tenant_id, 'branch' => 'chromepet', 'uhid' => 'P-1',
            'bill_date' => '2026-01-03', 'status' => 'Sale', 'patient_type' => 'OP',
            'service_type' => 'Consultation', 'net_amount' => 100, 'visit_id' => 'V1'];
        BillItem::factory()->create($billing);
        BillItem::factory()->create(array_replace($billing, ['visit_id' => 'V2', 'net_amount' => 200]));
        BillItem::factory()->create(array_replace($billing, ['status' => 'Refund', 'net_amount' => -25]));
        BillItem::factory()->create(array_replace($billing, ['tenant_id' => $other->id, 'net_amount' => 9000]));
        BillItem::factory()->create(array_replace($billing, ['branch' => 'oragadam', 'net_amount' => 9000]));
        BillItem::factory()->create(array_replace($billing, ['bill_date' => '2026-01-01', 'net_amount' => 9000]));

        $url = '/api/v1/analytics/registrations?branch=chromepet&from=2026-01-01&to=2026-01-03';
        $this->actingAs($admin)->getJson($url)->assertOk()
            ->assertJsonPath('data.kpis.total', 1)
            ->assertJsonPath('data.kpis.active', 0)
            ->assertJsonPath('data.kpis.deactivated', 1)
            ->assertJsonPath('data.conversion.metrics.op.patients', 1)
            ->assertJsonPath('data.conversion.revenue', 275)
            ->assertJsonPath('data.conversion.repeat_op_patients', 1);
        $this->getJson('/api/v1/analytics/comparison/registration?branch=chromepet&year=2026')
            ->assertOk()->assertJsonPath('data.0.registrations', 1);

        $this->getJson($url.'&'.http_build_query(['genders' => ["Female' OR 1=1 --"]]))
            ->assertOk()->assertJsonPath('data.kpis.total', 0);
        $this->getJson($url.'&'.http_build_query(['payers' => ["CASH' OR 1=1 --"]]))
            ->assertOk()->assertJsonPath('data.kpis.total', 0);
        $this->getJson('/api/v1/analytics/registrations?branch='.urlencode("chromepet' OR 1=1 --"))
            ->assertUnprocessable();

        $viewer = User::factory()->create(['branch' => 'chromepet']);
        $this->actingAs($viewer)->getJson($url)->assertOk()->assertJsonPath('data.kpis.total', 0);
        $this->getJson('/api/v1/analytics/registrations?branch=oragadam')->assertForbidden();
    }

    public function test_diagnostic_latest_versions_tenant_and_department_filters(): void
    {
        $admin = User::factory()->admin()->create();
        $other = Tenant::create(['name' => 'Other hospital', 'slug' => 'other', 'is_active' => true]);
        $base = [
            'tenant_id' => $admin->tenant_id, 'branch' => 'chromepet', 'uhid' => 'P-1',
            'order_date' => '2026-01-02', 'import_log_id' => 1, 'identity' => str_repeat('a', 64),
            'fingerprint' => str_repeat('b', 64), 'service_name' => 'Blood test', 'department' => 'Laboratory',
            'status' => 'In Progress', 'acknowledged_at' => '2026-01-02 10:00:00',
            'result_at' => '2026-01-02 10:30:00', 'verified_at' => '2026-01-02 10:45:00',
        ];
        LabOrder::forceCreate($base);
        LabOrder::forceCreate(array_replace($base, ['status' => 'Completed', 'tat_minutes' => 45, 'processing_minutes' => 30]));
        LabOrder::forceCreate(array_replace($base, ['tenant_id' => $other->id, 'status' => 'Cancelled']));
        LabOrder::forceCreate(array_replace($base, ['branch' => 'oragadam', 'status' => 'Cancelled']));
        $url = '/api/v1/analytics/diagnostics/lab?branch=chromepet&from=2026-01-01&to=2026-01-03';

        $this->actingAs($admin)->getJson($url)->assertOk()
            ->assertJsonPath('data.kpis.total', 1)
            ->assertJsonPath('data.kpis.completed', 1)
            ->assertJsonPath('data.kpis.patients', 1)
            ->assertJsonPath('data.kpis.avg_tat', 45)
            ->assertJsonPath('data.timings.4.average', 15);
        $this->getJson($url.'&'.http_build_query(['departments' => ["Laboratory' OR 1=1 --"]]))
            ->assertForbidden();
        $this->getJson($url.'&'.http_build_query(['genders' => ["Female' OR 1=1 --"]]))
            ->assertOk()->assertJsonPath('data.kpis.total', 0);
        $this->getJson('/api/v1/analytics/diagnostics/'.urlencode("lab' OR 1=1 --"))->assertNotFound();
        $this->getJson('/api/v1/analytics/comparison/lab?branch=chromepet&year=2026')
            ->assertOk()->assertJsonPath('data.0.orders', 1)->assertJsonPath('data.0.completed', 1);
    }
}
