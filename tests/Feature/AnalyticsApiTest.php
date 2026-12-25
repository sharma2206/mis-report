<?php

namespace Tests\Feature;

use App\Models\BillItem;
use App\Models\CashierCollection;
use App\Models\ErAdmission;
use App\Models\HospitalBranch;
use App\Models\IpAdmission;
use App\Models\Surgery;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_comparisons_use_module_specific_metrics_and_branch_scope(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        foreach (['chromepet', 'oragadam'] as $branch) {
            Surgery::create([
                'tenant_id' => $admin->tenant_id, 'branch' => $branch, 'surgery_date' => '2025-02-01',
                'status' => 'Completed', 'surgery_category' => 'Major',
            ]);
        }
        $url = '/api/v1/analytics/comparison/';
        $this->getJson($url.'surgery?branch=chromepet&year=2025')->assertOk()
            ->assertJsonPath('data.1.surgeries', 1)->assertJsonPath('data.1.completed', 1)
            ->assertJsonMissingPath('data.1.revenue')->assertJsonMissingPath('data.0.surgeries');
        foreach (['doctors', 'departments', 'pharmacy', 'lab', 'radiology', 'registration', 'patients', 'encounters', 'payments'] as $module) {
            $this->getJson($url.$module.'?branch=chromepet&year=2025')->assertOk()->assertJsonCount(12, 'data');
        }
        $this->getJson($url.'surgery?branch=chromepet&year=1800')->assertUnprocessable();
    }

    public function test_monthly_trend_compares_billing_and_operational_metrics_with_filters(): void
    {
        $admin = User::factory()->admin()->create();
        $admin->userDepartments()->create(['department' => 'Cardiology']);
        foreach ([
            ['chromepet', '2025-01-03', 'Cardiology', 'Sale', 100],
            ['chromepet', '2026-01-04', 'Cardiology', 'Sale', 200],
            ['chromepet', '2026-01-05', 'Cardiology', 'Active', 0],
            ['chromepet', '2026-01-05', 'Cardiology', 'Refund', -200],
            ['chromepet', '2026-01-06', 'Imaging', 'Sale', 400],
            ['oragadam', '2026-01-04', 'Cardiology', 'Sale', 500],
        ] as [$branch, $date, $department, $status, $amount]) {
            BillItem::factory()->forBranch($branch)->forDate($date)->create([
                'tenant_id' => $admin->tenant_id,
                'treating_department' => $department,
                'patient_type' => 'OP',
                'uhid' => 'Monthly-test-patient',
                'visit_id' => 'Monthly-test-visit',
                'status' => $status,
                'net_amount' => $amount,
            ]);
        }

        BillItem::factory()->sale()->forBranch('chromepet')->forDate('2026-01-07')->create([
            'tenant_id' => $admin->tenant_id,
            'treating_department' => 'Cardiology',
            'patient_type' => 'OP',
            'uhid' => null,
            'visit_id' => 'Missing-patient',
            'net_amount' => 0,
        ]);

        foreach (['2025' => 150, '2026' => 300] as $year => $collectionAmount) {
            $attributes = ['tenant_id' => $admin->tenant_id, 'branch' => 'chromepet'];
            IpAdmission::create($attributes + [
                'admission_date' => "{$year}-01-31",
                'discharge_date' => "{$year}-02-01 01:00:00",
                'treating_department' => 'Cardiology',
            ]);
            ErAdmission::create($attributes + [
                'admission_date' => "{$year}-01-08",
                'treating_department' => 'Cardiology',
            ]);
            Surgery::create($attributes + [
                'surgery_date' => "{$year}-01-10",
                'surgery_department' => 'Cardiology',
            ]);
            CashierCollection::factory()->create($attributes + [
                'collection_date' => "{$year}-01-11",
                'user_department' => 'Cardiology',
                'paid_amount' => $collectionAmount,
            ]);
        }

        $url = '/api/v1/analytics/charts/monthly-trend?branch=chromepet&departments[]=Cardiology';
        $this->actingAs($admin)->getJson($url.'&year=2026')
            ->assertOk()
            ->assertJsonCount(12, 'data')
            ->assertJsonPath('data.0.revenue', 0)
            ->assertJsonPath('data.0.patients', 1)
            ->assertJsonPath('data.0.has_data', true)
            ->assertJsonPath('data.0.op_visits', 1)
            ->assertJsonPath('data.0.ip_admissions', 1)
            ->assertJsonPath('data.0.er_visits', 1)
            ->assertJsonPath('data.0.surgeries', 1)
            ->assertJsonPath('data.0.collections', 300)
            ->assertJsonPath('data.0.collection_transactions', 1)
            ->assertJsonPath('data.0.ip_discharges', null)
            ->assertJsonPath('data.1.ip_discharges', 1)
            ->assertJsonPath('data.1.collections', null)
            ->assertJsonPath('data.1.has_data', false);
        $this->getJson($url.'&year=2025')
            ->assertOk()
            ->assertJsonPath('data.0.revenue', 100)
            ->assertJsonPath('data.0.collections', 150)
            ->assertJsonPath('data.0.surgeries', 1)
            ->assertJsonPath('data.0.has_data', true);
        $this->getJson('/api/v1/analytics/charts/monthly-trend?branch=chromepet,oragadam&departments[]=Cardiology&year=2026')
            ->assertOk()
            ->assertJsonPath('data.0.op_visits', 2);
    }

    public function test_encounter_analytics_compares_recorded_volumes_and_signed_revenue(): void
    {
        $admin = User::factory()->admin()->create();
        foreach ([
            ['chromepet', '2026-11-01', 'OP', 'Visit-1', 'Sale', 'Lab', 500],
            ['chromepet', '2026-11-01', 'OP', 'Visit-1', 'Active', 'Lab', 100],
            ['chromepet', '2026-11-01', 'OP', 'Visit-1', 'Refund', 'Lab', -200],
            ['chromepet', '2026-11-01', 'OP', 'Cancelled visit', 'Cancelled', 'Lab', 700],
            ['oragadam', '2026-11-01', 'OP', 'Visit-1', 'Sale', 'Lab', 50],
            ['chromepet', '2026-11-02', 'OP', 'Visit-1', 'Sale', 'Lab', 125],
            ['chromepet', '2026-11-02', 'IP', 'Visit-2', 'Sale', 'Lab', 300],
            ['chromepet', '2026-11-02', 'ER', 'Visit-3', 'Sale', 'Lab', 200],
            ['chromepet', '2026-11-02', 'ER', 'Visit-3', 'Sale', 'Pharmacy', 600],
            ['chromepet', '2026-11-03', 'OP', 'Visit-4', 'Sale', 'Lab', 400],
        ] as [$branch, $day, $type, $visit, $status, $service, $amount]) {
            BillItem::factory()->forBranch($branch)->forDate($day)->create([
                'tenant_id' => $admin->tenant_id,
                'patient_type' => $type,
                'visit_id' => $visit,
                'status' => $status,
                'service_type' => $service,
                'net_amount' => $amount,
                'treating_department' => $status === 'Active' ? 'Imaging' : 'Cardiology',
            ]);
        }

        IpAdmission::create([
            'tenant_id' => $admin->tenant_id,
            'branch' => 'chromepet',
            'admission_date' => '2026-11-01',
            'treating_department' => 'Cardiology',
            'payer_name' => 'Test Payer',
            'actual_los' => 2.5,
            'ward' => 'General Ward',
            'discharge_type' => 'Routine',
            'discharge_date' => '2026-11-02 18:30:00',
        ]);
        IpAdmission::create([
            'tenant_id' => $admin->tenant_id,
            'branch' => 'chromepet',
            'admission_date' => '2026-10-31',
            'treating_department' => 'Neurology',
            'discharge_date' => '2026-11-02 23:59:59',
        ]);
        IpAdmission::create([
            'tenant_id' => $admin->tenant_id,
            'branch' => 'chromepet',
            'admission_date' => '2026-10-31',
            'discharge_date' => '2026-11-03 00:00:00',
        ]);
        ErAdmission::create([
            'tenant_id' => $admin->tenant_id,
            'branch' => 'oragadam',
            'admission_date' => '2026-11-02',
            'doctor_name' => 'ER Clinician',
            'short_stay' => true,
        ]);

        $this->actingAs($admin)
            ->getJson('/api/v1/analytics/encounters?branch=chromepet,oragadam&from=2026-11-01&to=2026-11-02')
            ->assertOk()
            ->assertJsonPath('data.totals.OP', ['volume' => 3, 'revenue' => 575])
            ->assertJsonPath('data.totals.IP', ['volume' => 1, 'revenue' => 300])
            ->assertJsonPath('data.totals.ER', ['volume' => 1, 'revenue' => 200])
            ->assertJsonPath('data.ip_discharges', 2)
            ->assertJsonCount(2, 'data.daily')
            ->assertJsonPath('data.daily.0.day', '2026-11-01')
            ->assertJsonPath('data.daily.0.OP.volume', 2)
            ->assertJsonPath('data.daily.0.IP.volume', 1)
            ->assertJsonPath('data.daily.1.ip_discharges', 2)
            ->assertJsonPath('data.daily.1.ER.volume', 1);

        $range = 'from=2026-11-01&to=2026-11-02';
        $this->getJson("/api/v1/analytics/encounters/op/breakdowns?branch=all&{$range}")
            ->assertOk()->assertJsonPath('data.groups.departments', [['category' => 'Cardiology', 'records' => 3]])
            ->assertJsonPath('data.groups.services.0.revenue', 575);
        $this->getJson("/api/v1/analytics/encounters/ip/breakdowns?branch=chromepet&{$range}")
            ->assertOk()->assertJsonPath('data.groups.wards.0.category', 'General Ward')
            ->assertJsonPath('data.indicators.average_los', 2.5)
            ->assertJsonPath('data.indicators.los_records', 1)
            ->assertJsonCount(2, 'data.groups.discharge_types');
        $this->getJson("/api/v1/analytics/encounters/er/breakdowns?branch=all&{$range}")
            ->assertOk()->assertJsonPath('data.groups.doctors.0.category', 'ER Clinician')
            ->assertJsonPath('data.indicators.short_stays', 1)
            ->assertJsonPath('data.groups.services', [['category' => 'Lab', 'records' => 1, 'revenue' => 200]]);
        $this->getJson("/api/v1/analytics/encounters/er/breakdowns?branch=chromepet&{$range}")
            ->assertOk()->assertJsonPath('data.groups.doctors', [])->assertJsonPath('data.indicators.short_stays', 0);

        $this->getJson("/api/v1/analytics/drilldown/op-visits?branch=all&{$range}")
            ->assertOk()->assertJsonPath('data.total', 3);
        $this->getJson('/api/v1/analytics/drilldown/op-visits?branch=chromepet&from=2026-11-01&to=2026-11-01')
            ->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.visit_id', 'Visit-1');
        $this->getJson("/api/v1/analytics/drilldown/admissions?branch=all&{$range}")
            ->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.branch', 'chromepet');
        $this->getJson('/api/v1/analytics/drilldown/discharges?branch=chromepet&from=2026-11-02&to=2026-11-02')
            ->assertOk()->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.data.0.event_date', '2026-11-02 23:59:59');
        $filteredDay = 'from=2026-11-02&to=2026-11-02&payers[]=Test%20Payer';
        $this->getJson("/api/v1/analytics/drilldown/discharges?branch=chromepet&{$filteredDay}")
            ->assertOk()->assertJsonPath('data.total', 1);
        $this->getJson("/api/v1/analytics/kpi/chromepet/2026-11-02?{$filteredDay}")
            ->assertOk()->assertJsonPath('data.discharge_count', 1);
        $this->getJson("/api/v1/analytics/drilldown/er-visits?branch=all&{$range}")
            ->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.branch', 'oragadam');
        $this->getJson("/api/v1/analytics/drilldown/er-visits?branch=chromepet&{$range}")
            ->assertOk()->assertJsonPath('data.total', 0);

        foreach (['op-revenue' => [5, 575], 'ip-revenue' => [1, 300], 'er-revenue' => [1, 200]] as $type => [$count, $revenue]) {
            $rows = $this->getJson("/api/v1/analytics/drilldown/{$type}?branch=all&{$range}")
                ->assertOk()->assertJsonPath('data.total', $count)->json('data.data');
            $this->assertEquals($revenue, array_sum(array_column($rows, 'net_amount')));
        }

        $this->getJson('/api/v1/analytics/encounters?branch=chromepet&from=2026-11-01&to=2026-11-02')
            ->assertOk()
            ->assertJsonPath('data.totals.OP.volume', 2)
            ->assertJsonPath('data.totals.ER.volume', 0);

        $this->getJson('/api/v1/analytics/encounters?branch=chromepet&from=2026-11-04&to=2026-11-04')
            ->assertOk()
            ->assertJsonPath('data.totals.OP.volume', 0)
            ->assertJsonPath('data.daily', []);
    }

    public function test_dashboard_occupancy_respects_department_scope_and_missing_capacity(): void
    {
        $admin = User::factory()->admin()->create();
        $admin->userDepartments()->create(['department' => 'Cardiology']);
        $url = '/api/v1/analytics/kpi/chromepet/2026-11-03';
        $this->actingAs($admin)->getJson($url)->assertOk()
            ->assertJsonPath('data.bed_occupancy', null)
            ->assertJsonPath('data.bed_occupancy_pct', null);

        $branch = HospitalBranch::where('tenant_id', $admin->tenant_id)->where('key', 'chromepet')->firstOrFail();
        $branch->update(['bed_count' => 10]);
        foreach (['Cardiology', 'Neurology'] as $department) {
            IpAdmission::create([
                'tenant_id' => $admin->tenant_id,
                'branch' => 'chromepet',
                'admission_date' => '2026-11-01',
                'treating_department' => $department,
            ]);
        }
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.bed_occupancy', 2)
            ->assertJsonPath('data.bed_occupancy_pct', 20);
        $this->getJson($url.'?departments[]=Cardiology')->assertOk()
            ->assertJsonPath('data.bed_occupancy', 1)
            ->assertJsonPath('data.bed_occupancy_pct', null);
        $branch->update(['bed_count' => 0]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.bed_occupancy_pct', null);
    }

    public function test_net_revenue_reconciles_for_dashboard_trend_services_and_mis(): void
    {
        $admin = User::factory()->admin()->create();
        foreach ([
            ['chromepet', 'Sale', 'OP', 'Consultation', 'Cardiology', 100],
            ['chromepet', 'Refund', 'OP', 'Consultation', 'Cardiology', -20],
            ['chromepet', 'Active', 'OP', 'Consultation', 'Cardiology', 25],
            ['chromepet', 'Sale', 'OP', 'Pharmacy', 'Cardiology', 30],
            ['chromepet', 'Refund', 'OP', 'Pharmacy', 'Cardiology', -5],
            ['chromepet', 'Sale', null, 'Other', null, 7],
            ['chromepet', 'Cancelled', 'OP', 'Consultation', 'Cardiology', 900],
            ['oragadam', 'Sale', 'ER', 'Consultation', 'Emergency', 40],
        ] as [$branch, $status, $type, $service, $department, $amount]) {
            BillItem::factory()->forBranch($branch)->forDate('2026-11-02')->create([
                'tenant_id' => $admin->tenant_id,
                'status' => $status,
                'patient_type' => $type,
                'service_type' => $service,
                'treating_department' => $department,
                'net_amount' => $amount,
            ]);
        }
        $this->actingAs($admin);
        $range = 'from=2026-11-01&to=2026-11-03';
        $branches = "branch=chromepet,oragadam&{$range}";

        $this->getJson("/api/v1/analytics/kpi/chromepet,oragadam/2026-11-03?{$range}")
            ->assertOk()->assertJsonPath('data.total_revenue', 177)->assertJsonPath('data.pharmacy_sales', 25);
        $this->getJson("/api/v1/analytics/kpi/all/2026-11-03?{$range}")
            ->assertOk()->assertJsonPath('data.total_revenue', 177);
        $this->getJson("/api/v1/analytics/kpi/chromepet,invalid/2026-11-03?{$range}")
            ->assertUnprocessable();

        $day = $this->getJson("/api/v1/analytics/charts/daily-trend?{$branches}")->assertOk()->json('data.0');
        $this->assertSame('2026-11-02', $day['day']);
        $this->assertEquals(177, $day['revenue']);
        $this->assertEquals(105, $day['op_revenue']);
        $this->assertEquals(25, $day['ph_revenue']);
        $this->assertEquals(7, $day['other_revenue']);
        $this->assertEquals(40, $day['er_revenue']);

        $service = $this->getJson("/api/v1/analytics/service-revenue?{$branches}")->assertOk();
        $this->assertEquals(177, $service->json('data.total_revenue'));
        $pharmacy = $this->getJson("/api/v1/analytics/service-revenue?{$branches}&service_categories[]=Pharmacy")->assertOk();
        $this->assertEquals(25, $pharmacy->json('data.total_revenue'));

        $departments = $this->getJson("/api/v1/analytics/charts/dept-revenue?{$branches}")->assertOk()->json('data');
        $this->assertEquals(177, array_sum(array_column($departments, 'revenue')));
        $this->getJson('/api/v1/mis/chromepet/2026-11-02')->assertOk()
            ->assertJsonPath('data.totals.sales_ftd', 137)
            ->assertJsonPath('data.sales.ftd.other', 7);
    }

    public function test_brm_excludes_ibr_billing_only_for_chromepet(): void
    {
        $admin = User::factory()->admin()->create();
        foreach ([
            ['chromepet', null, 'Sale', 100],
            ['chromepet', 'Self Pay', 'Sale', 30],
            ['chromepet', '  ibr tariff  ', 'Sale', 40],
            ['chromepet', ' pppl-company ', 'Sale', 50],
            ['chromepet', 'IBR TARIFF', 'Refund', -10],
            ['oragadam', 'IBR TARIFF', 'Sale', 25],
        ] as [$branch, $payer, $status, $amount]) {
            BillItem::factory()->forBranch($branch)->forDate('2026-11-02')->create([
                'tenant_id' => $admin->tenant_id,
                'payer_name' => $payer,
                'status' => $status,
                'net_amount' => $amount,
                'treating_doctor' => 'Dr BRM',
                'treating_department' => 'Cardiology',
            ]);
        }

        $this->actingAs($admin);
        foreach ([
            ['chromepet', '', 210, 5],
            ['chromepet', '&exclude_ibr=1', 130, 2],
            ['chromepet,oragadam', '&exclude_ibr=1', 155, 3],
        ] as [$branch, $filter, $expectedRevenue, $expectedTransactions]) {
            $query = "branch={$branch}&from=2026-11-01&to=2026-11-03{$filter}";

            $this->getJson("/api/v1/analytics/doctor-performance?{$query}")
                ->assertOk()
                ->assertJsonPath('data.total_revenue', $expectedRevenue);

            $departments = $this->getJson("/api/v1/analytics/charts/dept-revenue?{$query}")
                ->assertOk()->json('data');
            $this->assertEquals($expectedRevenue, $departments[0]['revenue']);
            $this->assertEquals($expectedTransactions, $departments[0]['transactions']);
        }
    }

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
            'payer_type' => 'insurance',
            'admission_source' => 'Emergency',
        ]);

        $response = $this->actingAs($user)->getJson('/api/v1/analytics/admissions?branch=chromepet&from=2026-10-31&to=2026-11-06');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.by_dept.0.department', 'Cardiology')
            ->assertJsonPath('data.by_dept.0.count', 1)
            ->assertJsonPath('data.by_gender.0.gender', 'Male')
            ->assertJsonPath('data.by_gender.0.count', 1)
            ->assertJsonPath('data.by_payer_type.0.payer_type', 'insurance')
            ->assertJsonPath('data.by_payer_type.0.count', 1)
            ->assertJsonPath('data.by_source.0.admission_source', 'Emergency')
            ->assertJsonPath('data.by_source.0.count', 1);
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
            'actual_los' => 2.5,
            'mlc' => true,
        ]);
        IpAdmission::create([
            'tenant_id' => TenantContext::id(),
            'branch' => 'chromepet',
            'admission_no' => 'ADM003',
            'admission_date' => '2026-11-03',
            'age' => '30 Y',
        ]);

        $this->actingAs($user)
            ->getJson('/api/v1/analytics/ip-demographics?branch=chromepet&from=2026-10-31&to=2026-11-06')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.by_age_group.0.label', '19-40')
            ->assertJsonPath('data.by_age_group.0.count', 2)
            ->assertJsonPath('data.avg_los_days', 2.5)
            ->assertJsonPath('data.mlc_count', 1);

        $this->getJson('/api/v1/analytics/ip-demographics?branch=chromepet&from=2026-11-03&to=2026-11-03')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.avg_los_days', null)
            ->assertJsonPath('data.mlc_count', 0);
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
