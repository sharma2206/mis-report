<?php

namespace Tests\Feature;

use App\Models\Hospital;
use App\Models\HospitalBranch;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class BranchManagementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_can_manage_branches_within_their_tenant(): void
    {
        $admin = User::factory()->admin()->create();
        $hospital = Hospital::where('tenant_id', $admin->tenant_id)->firstOrFail();
        $other = Tenant::create(['slug' => 'branch-crud-other', 'name' => 'Other']);
        $foreignHospital = Hospital::create(['tenant_id' => $other->id, 'slug' => 'other', 'name' => 'Other']);
        $foreignBranch = HospitalBranch::withoutGlobalScopes()->create([
            'tenant_id' => $other->id, 'hospital_id' => $foreignHospital->id, 'name' => 'Foreign', 'key' => 'foreign',
        ]);
        $path = '/api/v1/admin/branches';
        $payload = ['hospital_id' => $hospital->id, 'key' => 'qa-branch', 'name' => 'QA Branch', 'bed_count' => 7, 'is_active' => true];

        $this->actingAs(User::factory()->create(['role' => 'viewer']))->getJson($path)->assertForbidden();
        $this->actingAs($admin)->getJson($path)->assertOk()->assertJsonMissing(['id' => $foreignBranch->id, 'key' => 'foreign']);
        $this->postJson($path, array_replace($payload, ['hospital_id' => $foreignHospital->id]))->assertUnprocessable();
        $id = $this->postJson($path, $payload + ['tenant_id' => $other->id])->assertCreated()
            ->assertJsonPath('data.tenant_id', $admin->tenant_id)->json('data.id');
        $this->postJson($path, $payload)->assertUnprocessable()->assertJsonValidationErrors('key');
        $this->putJson("$path/$id", $payload)->assertUnprocessable()->assertJsonValidationErrors('key');
        unset($payload['key']);
        $this->putJson("$path/$id", array_replace($payload, ['bed_count' => 12]))->assertOk()->assertJsonPath('data.bed_count', 12);
        $this->deleteJson("$path/$foreignBranch->id")->assertNotFound();
        $this->deleteJson("$path/$id")->assertNoContent();
        $this->assertDatabaseHas('branches', ['id' => $id, 'key' => 'qa-branch', 'is_active' => false]);
        $this->getJson('/api/v1/branches')->assertOk()->assertJsonMissing(['key' => 'qa-branch']);
        $this->putJson("$path/$id", $payload)->assertOk()->assertJsonPath('data.is_active', true);
        $this->getJson('/api/v1/branches')->assertOk()->assertJsonFragment(['key' => 'qa-branch']);
    }
}
