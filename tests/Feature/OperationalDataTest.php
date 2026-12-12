<?php

namespace Tests\Feature;

use App\Models\ImportLog;
use App\Models\IpAdmission;
use App\Models\User;
use App\Models\UserDepartment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationalDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_census_and_missing_sources_follow_the_selected_date(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'branch' => 'chromepet']);
        UserDepartment::create(['user_id' => $staff->id, 'department' => 'Cardiology']);
        $branch = ['tenant_id' => $staff->tenant_id, 'branch' => 'chromepet'];

        $department = $branch + ['treating_department' => 'Cardiology'];
        IpAdmission::create($department + [
            'admission_no' => 'active',
            'admission_date' => '2026-01-01',
        ]);
        IpAdmission::create($department + [
            'admission_no' => 'discharged',
            'admission_date' => '2026-01-01',
            'discharge_date' => '2026-01-10 10:00:00',
        ]);
        IpAdmission::create($department + [
            'admission_no' => 'future',
            'admission_date' => '2026-01-11',
        ]);
        IpAdmission::create($branch + [
            'admission_no' => 'different-department',
            'admission_date' => '2026-01-10',
            'treating_department' => 'Orthopaedics',
        ]);
        ImportLog::create($branch + [
            'report_type' => 'er',
            'report_date' => '2026-01-10',
            'status' => 'success',
            'rows_imported' => 0,
        ]);

        $params = '?branch=chromepet&date=2026-01-10';
        $this->actingAs($staff)
            ->getJson('/api/v1/operational/kpis'.$params)
            ->assertOk()
            ->assertJsonPath('data.current_ip', 1)
            ->assertJsonPath('data.pending_discharge', 1)
            ->assertJsonPath('data.today_discharges', 1)
            ->assertJsonPath('data.today_er', 0)
            ->assertJsonPath('data.today_op', null)
            ->assertJsonPath('data.today_surgeries', null)
            ->assertJsonPath('data.source_dates.ip', '2026-01-01');

        $bedResponse = $this->getJson('/api/v1/operational/bed-occupancy'.$params)->assertOk();
        $this->assertSame(1, $bedResponse->json('data.occupied'));
        $this->assertNull($bedResponse->json('data.occupancy_pct'));
        $trend = collect($bedResponse->json('data.occ_trend'))->keyBy('day');
        $this->assertSame(2, $trend->get('2026-01-09')['occupancy']);
        $this->assertSame(1, $trend->get('2026-01-10')['occupancy']);
        $this->assertFalse($trend->has('2026-01-11'));
    }
}
