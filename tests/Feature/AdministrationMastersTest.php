<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Hospital;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AdministrationMastersTest extends TestCase
{
    use DatabaseTransactions;

    public function test_all_five_masters_and_role_grants(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $create = fn ($kind, $data) => $this->postJson("/api/admin/$kind", $data + ['is_active' => true])->assertCreated()->json('id');
        $branch = $create('branches', ['key' => 'lab-west', 'name' => 'Lab West', 'hospital_id' => Hospital::where('tenant_id', $admin->tenant_id)->value('id')]);
        $department = $create('departments', ['code' => 'LAB', 'name' => 'Laboratory']);
        $sub = $create('sub-departments', ['code' => 'PATH', 'name' => 'Pathology', 'department_id' => $department]);
        $permission = $create('permissions', ['slug' => 'lab.view', 'name' => 'View laboratory', 'module' => 'Laboratory', 'action' => 'view']);
        $role = $create('roles', ['slug' => 'lab-manager', 'name' => 'Laboratory manager', 'permission_ids' => [$permission]]);
        $this->getJson("/api/admin/roles/$role")->assertOk()->assertJsonPath('permissions.0.id', $permission);
        $this->deleteJson("/api/admin/permissions/$permission")->assertConflict();
        $this->deleteJson("/api/admin/departments/$department")->assertConflict();
        $this->putJson("/api/admin/roles/$role/permissions", ['permission_ids' => []])->assertOk()->assertJsonCount(0, 'permissions');
        $this->postJson("/api/admin/roles/$role/permissions", ['permission_ids' => [$permission]])->assertOk();
        $this->patchJson("/api/admin/branches/$branch/status", ['is_active' => false])->assertOk()->assertJsonPath('is_active', false);
        $this->putJson("/api/admin/sub-departments/$sub", ['code' => 'PATH', 'name' => 'Pathology East', 'department_id' => $department, 'is_active' => true])->assertOk();
        $this->getJson('/api/admin/sub-departments?search=East&sort=code&department_id='.$department)->assertOk()->assertJsonPath('data.0.id', $sub);
        $this->deleteJson("/api/admin/sub-departments/$sub")->assertNoContent();
        $this->deleteJson("/api/admin/departments/$department")->assertNoContent();
        $this->deleteJson("/api/admin/roles/$role")->assertNoContent();
    }

    public function test_grants_and_revocations_take_effect_for_an_existing_session(): void
    {
        $admin = User::factory()->admin()->create();
        $viewer = User::factory()->create();
        $this->actingAs($admin);
        $role = $this->postJson('/api/admin/roles', [
            'name' => 'Master reader', 'slug' => 'master-reader', 'is_active' => true,
        ])->assertCreated()->json('id');
        $permission = \App\Models\Permission::where('slug', 'master_departments.view')->firstOrFail();
        $viewer->roles()->attach($role);
        $this->actingAs($viewer)->getJson('/api/admin/departments')->assertForbidden();
        $this->actingAs($admin)->putJson("/api/admin/roles/$role/permissions", ['permission_ids' => [$permission->id]])->assertOk();
        $this->actingAs($viewer)->getJson('/api/admin/departments')->assertOk();
        $this->actingAs($admin)->patchJson("/api/admin/permissions/$permission->id/status", ['is_active' => false])->assertOk();
        $this->actingAs($viewer)->getJson('/api/admin/departments')->assertForbidden();
    }

    public function test_branch_master_lists_hospital_and_saved_details(): void
    {
        $admin = User::factory()->admin()->create();
        $hospital = Hospital::where('tenant_id', $admin->tenant_id)->firstOrFail();
        $branch = $this->actingAs($admin)->postJson('/api/admin/branches', [
            'key' => 'west-campus',
            'name' => 'West Campus',
            'hospital_id' => $hospital->id,
            'bed_count' => 22,
            'city' => 'Chennai',
            'email' => 'west@example.test',
            'is_active' => true,
        ])->assertCreated()->json();

        $this->getJson('/api/admin/branches?search=west-campus&sort=bed_count')
            ->assertOk()
            ->assertJsonPath('data.0.id', $branch['id'])
            ->assertJsonPath('data.0.hospital.name', $hospital->name)
            ->assertJsonPath('data.0.bed_count', 22)
            ->assertJsonPath('data.0.city', 'Chennai')
            ->assertJsonPath('data.0.email', 'west@example.test');
    }

    public function test_hospital_master_crud_is_tenant_scoped_and_protects_branches(): void
    {
        $admin = User::factory()->admin()->create();
        $viewer = User::factory()->create();
        $other = Tenant::create(['slug' => 'hospital-master-other', 'name' => 'Other']);
        $foreign = Hospital::create(['tenant_id' => $other->id, 'slug' => 'west', 'name' => 'Other West']);
        $url = '/api/admin/hospitals';
        $data = ['slug' => 'west', 'name' => 'West Hospital', 'timezone' => 'Asia/Kolkata', 'currency' => 'INR', 'is_active' => true];

        $this->actingAs($viewer)->getJson($url)->assertForbidden();
        $hospital = $this->actingAs($admin)->postJson($url, $data)->assertCreated()->json('id');
        $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->getJson("$url/$foreign->id")->assertNotFound();
        $this->getJson("$url?search=west")->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.branches_count', 0);
        $this->putJson("$url/$hospital", array_replace($data, ['name' => 'West Medical Centre']))->assertOk()->assertJsonPath('name', 'West Medical Centre');
        $this->patchJson("$url/$hospital/status", ['is_active' => false])->assertOk()->assertJsonPath('is_active', false);
        $branch = $this->postJson('/api/admin/branches', ['key' => 'hospital-west', 'name' => 'West Branch', 'hospital_id' => $hospital, 'is_active' => true])->assertCreated()->json('id');
        $this->getJson("$url/$hospital")->assertOk()->assertJsonPath('branches_count', 1);
        $this->deleteJson("$url/$hospital")->assertConflict();
        $this->deleteJson("/api/admin/branches/$branch")->assertNoContent();
        $this->deleteJson("$url/$hospital")->assertNoContent();
        $this->getJson("$url/$hospital")->assertNotFound();
    }

    public function test_tenant_and_permission_boundaries(): void
    {
        $admin = User::factory()->admin()->create();
        $viewer = User::factory()->create();
        $tenant = Tenant::create(['slug' => 'other-masters', 'name' => 'Other']);
        $foreign = Department::withoutGlobalScopes()->create(['name' => 'Other', 'code' => 'OTHER', 'tenant_id' => $tenant->id]);
        $this->actingAs($viewer)->getJson('/api/admin/departments')->assertForbidden();
        $this->actingAs($admin)->getJson("/api/admin/departments/$foreign->id")->assertNotFound();
        $this->postJson('/api/admin/sub-departments', ['name' => 'Other', 'code' => 'TEST', 'is_active' => true, 'department_id' => $foreign->id])->assertUnprocessable();
        $this->patchJson('/api/admin/roles/'.Role::where('slug', 'system_administrator')->value('id').'/status', ['is_active' => false])->assertForbidden();
    }

    public function test_import_preview_is_read_only_and_commit_is_atomic(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $url = '/api/admin/departments';
        $upload = fn ($lines) => ['file' => UploadedFile::fake()->createWithContent('departments.csv', "code,name,is_active\n".$lines)];
        $duplicates = $upload("LAB,Lab A,1\nLAB,Lab B,1");
        $this->postJson("$url/import/preview", $duplicates)->assertOk()->assertJsonPath('invalid', 1);
        $this->postJson("$url/import", $duplicates)->assertUnprocessable();
        $valid = $upload('LAB,Lab A,1');
        $this->postJson("$url/import/preview", $valid)->assertOk()->assertJsonPath('invalid', 0);
        $this->assertDatabaseMissing('departments', ['code' => 'LAB']);
        $this->postJson("$url/import", $valid)->assertOk()->assertJsonPath('imported', 1);
        $download = $this->getJson("$url/export?format=xlsx")->assertDownload('departments.xlsx');
        $workbook = UploadedFile::fake()->createWithContent('departments.xlsx', $download->streamedContent());
        $this->postJson("$url/import/preview", ['file' => $workbook])->assertOk()->assertJsonPath('invalid', 1)
            ->assertJsonPath('rows.0.data.code', 'LAB');
        $this->getJson("$url/export?format=csv")->assertDownload('departments.csv');
    }
}
