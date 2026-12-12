<?php

namespace Tests\Feature;

use App\Models\ImportLog;
use App\Models\IpAdmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MisAccessAndRollbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_summary_and_import_history_follow_branch_permissions(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'branch' => 'chromepet']);
        $this->importLog($staff, 'chromepet');
        $this->importLog($staff, 'oragadam');

        $history = $this->actingAs($staff)->getJson('/api/v1/mis/import-logs')->assertOk();
        $history->assertJsonCount(1, 'data')->assertJsonPath('data.0.branch', 'chromepet');
        $this->assertStringContainsString('no-store', $history->headers->get('Cache-Control'));

        $this->getJson('/api/v1/mis/dashboard/2026-01-01')->assertOk()
            ->assertJsonStructure(['data' => ['chromepet']])
            ->assertJsonMissingPath('data.oragadam');
    }

    public function test_print_requires_current_credentials_and_sends_private_headers(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'branch' => 'chromepet']);
        $print = $this->actingAs($staff)->get('/print/chromepet/2026-01-01')->assertOk();
        $print->assertHeader('X-XSS-Protection', '0');
        $print->assertSee('js/print-preview.js');
        $this->assertStringContainsString('no-store', $print->headers->get('Cache-Control'));

        $staff->update(['password_changed_at' => now()->subYears(2)]);
        $this->actingAs($staff)->get('/print/chromepet/2026-01-01')->assertForbidden();
    }

    public function test_only_current_successful_batch_can_remove_source_rows(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'branch' => 'chromepet']);
        $earlier = $this->importLog($staff, 'chromepet');
        $latest = $this->importLog($staff, 'chromepet');
        $failed = $this->importLog($staff, 'chromepet', 'failed');
        $admission = IpAdmission::create([
            'tenant_id' => $staff->tenant_id,
            'branch' => 'chromepet',
            'admission_date' => '2026-01-01',
            'admission_no' => 'current',
        ]);

        $this->actingAs($staff)->deleteJson('/api/v1/mis/import-logs/'.$earlier->id)->assertConflict();
        $this->deleteJson('/api/v1/mis/import-logs/'.$failed->id)->assertConflict();
        $this->assertDatabaseHas('ip_admissions', ['id' => $admission->id]);

        $this->deleteJson('/api/v1/mis/import-logs/'.$latest->id)->assertOk();
        $this->assertDatabaseMissing('ip_admissions', ['id' => $admission->id]);
        $this->assertDatabaseHas('import_logs', ['id' => $latest->id, 'status' => 'rolled_back']);
        $this->deleteJson('/api/v1/mis/import-logs/'.$earlier->id)->assertConflict();
    }

    private function importLog(User $user, string $branch, string $status = 'success'): ImportLog
    {
        return ImportLog::create([
            'tenant_id' => $user->tenant_id,
            'branch' => $branch,
            'report_date' => '2026-01-01',
            'report_type' => 'ip',
            'status' => $status,
        ]);
    }
}
