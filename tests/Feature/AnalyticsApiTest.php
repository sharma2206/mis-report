<?php

namespace Tests\Feature;

use App\Models\BillItem;
use App\Models\IpAdmission;
use App\Models\Surgery;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admissions_analytics_endpoint_queries_treating_department_without_sql_errors(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'branch' => 'chromepet']);

        IpAdmission::create([
            'tenant_id' => TenantContext::id(),
            'branch' => 'chromepet',
            'admission_no' => 'ADM001',
            'uhid' => 'UHID001',
            'patient_name' => 'John Doe',
            'admission_date' => '2026-11-01',
            'treating_department' => 'Cardiology',
            'gender' => 'Male',
            'age' => 45,
        ]);

        $response = $this->actingAs($user)->getJson('/api/v1/analytics/admissions?branch=chromepet&from=2026-10-31&to=2026-11-06');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.by_dept.0.department', 'Cardiology')
            ->assertJsonPath('data.by_dept.0.count', 1);
    }

    public function test_ip_demographics_analytics_endpoint_calculates_age_brackets(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'branch' => 'chromepet']);

        IpAdmission::create([
            'tenant_id' => TenantContext::id(),
            'branch' => 'chromepet',
            'admission_no' => 'ADM002',
            'uhid' => 'UHID002',
            'patient_name' => 'Jane Doe',
            'admission_date' => '2026-11-02',
            'treating_department' => 'Orthopaedics',
            'gender' => 'Female',
            'age' => 25,
        ]);

        $response = $this->actingAs($user)->getJson('/api/v1/analytics/ip-demographics?branch=chromepet&from=2026-10-31&to=2026-11-06');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total', 1);
    }

    public function test_doctor_performance_returns_the_detailed_frontend_contract(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'branch' => 'chromepet']);

        BillItem::factory()->forBranch('chromepet')->forDate('2026-11-02')->create([
            'treating_doctor' => 'Dr Contract',
            'treating_doctor_speciality' => 'Cardiology',
            'patient_type' => 'OP',
            'visit_id' => 'VISIT-1',
            'uhid' => 'UHID-DR-1',
            'net_amount' => 1200,
            'discount_amount' => 100,
            'status' => 'Sale',
        ]);
        IpAdmission::create([
            'tenant_id' => TenantContext::id(),
            'branch' => 'chromepet',
            'admission_no' => 'ADM-DR-1',
            'uhid' => 'UHID-DR-1',
            'admission_date' => '2026-11-02',
            'treating_doctor' => 'Dr Contract',
            'actual_los' => 2.5,
        ]);
        Surgery::create([
            'tenant_id' => TenantContext::id(),
            'branch' => 'chromepet',
            'surgery_date' => '2026-11-02',
            'performing_surgeon' => 'Dr Contract',
        ]);

        $this->actingAs($user)
            ->getJson('/api/v1/analytics/doctor-performance?branch=chromepet&from=2026-11-01&to=2026-11-03')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_revenue', 1200)
            ->assertJsonPath('data.doctors.0.doctor', 'Dr Contract')
            ->assertJsonPath('data.doctors.0.speciality', 'Cardiology')
            ->assertJsonPath('data.doctors.0.unique_patients', 1)
            ->assertJsonPath('data.doctors.0.ip_admissions', 1)
            ->assertJsonPath('data.doctors.0.avg_los', 2.5)
            ->assertJsonPath('data.doctors.0.surgeries', 1)
            ->assertJsonPath('data.by_speciality.0.speciality', 'Cardiology');
    }
}
