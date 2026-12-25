<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\PermissionGroup;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermissionAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_viewer_cannot_open_operational_or_branch_comparison(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer', 'branch' => null]);

        $this->actingAs($viewer)
            ->getJson('/api/v1/operational/kpis?branch=chromepet')
            ->assertForbidden();

        $this->actingAs($viewer)
            ->getJson('/api/v1/analytics/charts/branch-comparison?branch=chromepet')
            ->assertForbidden();
    }

    public function test_staff_passes_operational_permission(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'branch' => 'chromepet']);

        // Missing branch is a validation error, which means the permission check passed.
        $this->actingAs($staff)
            ->getJson('/api/v1/operational/kpis')
            ->assertStatus(422);
    }

    public function test_manager_cannot_manage_users(): void
    {
        $manager = User::factory()->manager('chromepet')->create();

        $this->actingAs($manager)
            ->getJson('/api/v1/users')
            ->assertForbidden();
    }

    public function test_assigned_rbac_role_replaces_legacy_manager_access(): void
    {
        $manager = User::factory()->manager()->create();
        $manager->roles()->detach();

        $group = PermissionGroup::firstOrCreate(
            ['slug' => 'core_access'],
            ['name' => 'Core', 'sort_order' => 1],
        );

        $permission = Permission::firstOrCreate(['slug' => 'dashboard.view'], [
            'group_id' => $group->id,
            'module' => 'dashboard',
            'action' => 'view',
            'name' => 'View Dashboard',
        ]);

        $role = Role::create([
            'name' => 'Reception',
            'slug' => 'reception',
            'type' => 'system',
            'is_active' => true,
        ]);

        $role->permissions()->attach($permission->id);
        $manager->roles()->attach($role->id);
        $manager->clearPermissionCache();

        $this->actingAs($manager)
            ->getJson('/api/v1/analytics/charts/branch-comparison?branch=chromepet')
            ->assertForbidden();
        $this->getJson('/api/v1/analytics/comparison/surgery?branch=chromepet&year=2025')->assertForbidden();
    }

    public function test_audit_log_is_scoped_to_the_user_branch(): void
    {
        $admin = User::factory()->admin()->create(['branch' => 'chromepet']);

        AuditLog::create([
            'user_id' => $admin->id,
            'event' => 'export_excel',
            'branch' => 'chromepet',
        ]);
        AuditLog::create([
            'user_id' => $admin->id,
            'event' => 'export_excel',
            'branch' => 'oragadam',
        ]);

        $response = $this->actingAs($admin)->getJson('/api/v1/audit-logs');

        $response->assertOk();
        $branches = collect($response->json('data'))->pluck('branch')->all();
        $this->assertContains('chromepet', $branches);
        $this->assertNotContains('oragadam', $branches);
    }

    public function test_scheduler_history_omits_other_branches_and_audit_payloads(): void
    {
        $admin = User::factory()->admin()->create(['branch' => 'chromepet']);
        AuditLog::record('scheduled_daily_report', ['recipients' => ['test@example.test']], 'chromepet');
        AuditLog::record('brm_email_sent', [], 'oragadam');

        $this->actingAs($admin)->getJson('/api/v1/scheduler/status')
            ->assertOk()
            ->assertJsonCount(1, 'data.recent_runs')
            ->assertJsonPath('data.recent_runs.0.branch', 'chromepet')
            ->assertJsonMissingPath('data.recent_runs.0.payload');
    }

    public function test_notifications_only_expose_activity_metadata_in_the_allowed_scope(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer', 'branch' => 'chromepet']);
        $other = User::factory()->create(['role' => 'viewer', 'branch' => 'oragadam']);
        AuditLog::create(['user_id' => $viewer->id, 'event' => 'login']);
        AuditLog::create(['user_id' => $other->id, 'event' => 'login']);
        AuditLog::create([
            'user_id' => $viewer->id,
            'event' => 'email_queued',
            'branch' => 'chromepet',
            'payload' => ['to' => 'recipient@example.test'],
            'ip_address' => '192.0.2.1',
        ]);

        $response = $this->actingAs($viewer)->getJson('/api/v1/notifications')->assertOk();
        $response->assertJsonCount(2, 'data');
        foreach ($response->json('data') as $event) {
            $this->assertSame($viewer->id, $event['user_id']);
            $this->assertArrayNotHasKey('payload', $event);
            $this->assertArrayNotHasKey('ip_address', $event);
            $this->assertArrayNotHasKey('email', $event['user']);
        }
    }
}
