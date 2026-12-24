<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Services\BusinessReview\ReviewMetrics;
use App\Services\BusinessReview\VerifiedLocalExtract;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BusinessReviewTest extends TestCase
{
    use DatabaseTransactions;

    private const DAY = '2026-09-01';

    private const PERIOD = '?from=2026-09-01&to=2026-09-01&branch=oragadam';

    private const BASE = '/api/v1/business-review/';

    private function admin(): User
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        return $user;
    }

    private function branch(User $u): int
    {
        return DB::table('branches')->where('tenant_id', $u->tenant_id)->where('key', 'oragadam')->value('id');
    }

    public function test_all_reporting_sections_accept_an_april_financial_year_or_month(): void
    {
        $this->admin();
        foreach (array_keys(ReviewMetrics::SECTIONS) as $section) {
            $this->getJson(self::BASE.$section.'?month=2026-09&branch=oragadam')->assertOk()
                ->assertJsonPath('data.scope.from', '2026-09-01')->assertJsonPath('data.scope.to', '2026-09-30');
        }
        $this->getJson(self::BASE.'overview?financial_year=2025&branch=oragadam')
            ->assertJsonPath('data.scope.from', '2025-04-01')->assertJsonPath('data.scope.to', '2026-03-31');
    }

    public function test_missing_sources_and_export_authorization(): void
    {
        $user = $this->admin();
        $this->getJson(self::BASE.'overview'.self::PERIOD)->assertOk()->assertJsonPath('data.metrics.net_revenue', null);
        $viewer = User::factory()->create(['branch' => 'oragadam']);
        $this->actingAs($viewer)->postJson(self::BASE.'exports/overview'.self::PERIOD, ['format' => 'xlsx'])->assertForbidden();
        $this->getJson(self::BASE.'op?from=2026-09-01&to=2026-09-30&branch=chromepet')->assertForbidden();
    }

    public function test_verified_batch_mapping_targets_growth_and_scoped_exports(): void
    {
        $u = $this->admin();
        $id = $this->branch($u);
        foreach ([['2026-09-01', 120], ['2025-09-01', 100]] as [$day,$value]) {
            $batch = DB::table('brm_batches')->insertGetId(['tenant_id' => $u->tenant_id, 'branch_id' => $id, 'day' => $day, 'source' => 'test_fixture',
                'revision' => 'synthetic', 'metrics' => '["net_revenue"]', 'dimensions' => '{"net_revenue":["speciality","department"]}', 'verified_by' => $u->id]);
            DB::table('brm_snapshots')->insert(['batch_id' => $batch, 'metric' => 'net_revenue', 'speciality' => 'Synthetic speciality', 'department' => 'Synthetic department',
                'source_record' => 'synthetic-only', 'value' => $value]);
        }
        $r = $this->getJson(self::BASE.'specialities'.self::PERIOD)->assertOk();
        $r->assertJsonPath('data.metrics.net_revenue', 120)->assertJsonPath('data.metrics.growth', 20)->assertJsonPath('data.groups.0.contribution', 100);
        $this->getJson(self::BASE.'overview?from=2026-09-01&to=2026-09-02&branch=oragadam')->assertJsonPath('data.metrics.net_revenue', null);
        $this->getJson(self::BASE.'overview'.self::PERIOD.'&department=Outside')->assertForbidden();
        $target = $this->postJson(self::BASE.'targets'.self::PERIOD, ['month' => '2026-09-01', 'metric' => 'net_revenue', 'branch_id' => $id, 'value' => 3000, 'proration' => 'calendar_days'])->assertCreated()->json('id');
        $this->putJson(self::BASE."targets/$target".self::PERIOD, ['status' => 'Approved'])->assertOk();
        $this->getJson(self::BASE.'targets'.self::PERIOD)->assertJsonPath('data.metrics.achievement', 120);
        foreach (['xlsx', 'pdf'] as $format) {
            $ticket = $this->postJson(self::BASE.'exports/overview'.self::PERIOD, ['format' => $format])->assertStatus(202)->json('ticket');
            $this->assertStringStartsWith('v2:', Cache::get('brm-file-'.$ticket));
            $response = $this->get(self::BASE."exports/$ticket".self::PERIOD)->assertOk();
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertStringStartsWith($format === 'xlsx' ? 'PK' : '%PDF', $response->getContent());
            Cache::put('brm-file-'.$ticket, 'v2:invalid', 60);
            $this->get(self::BASE."exports/$ticket".self::PERIOD)->assertStatus(503);
        }
    }

    public function test_action_audit_and_pilot_reconciliation(): void
    {
        $u = $this->admin();
        $id = $this->branch($u);
        $meeting = $this->postJson(self::BASE.'meetings'.self::PERIOD, ['meeting_date' => self::DAY, 'branch_id' => $id, 'title' => 'Synthetic meeting'])->assertCreated()->json('id');
        $action = $this->postJson(self::BASE.'brm-actions'.self::PERIOD, ['meeting_id' => $meeting, 'title' => 'Synthetic item', 'owner_id' => $u->id, 'due_date' => self::DAY, 'status' => 'Pending'])->assertCreated()->json('id');
        $this->putJson(self::BASE."brm-actions/$action".self::PERIOD, ['status' => 'Completed', 'comment' => 'Synthetic review'])->assertOk();
        $this->getJson(self::BASE."brm-actions/$action".self::PERIOD)->assertJsonPath('updates.data.0.comment', 'Synthetic review');
        $this->artisan('brm:import-pilot-references', ['tenant' => $u->tenant_id])->assertSuccessful();
        $period = '?from=2026-09-01&to=2026-09-30&branch=oragadam';
        $row = $this->getJson(self::BASE.'reconciliation'.$period)->assertOk()->json('rows.data.0');
        $this->assertNull($row['source_value']);
        $differences = $this->getJson(self::BASE.'reconciliation'.$period)->json('published_differences');
        $this->assertEquals(716840, collect($differences)->firstWhere('metric', 'OP revenue')['published_difference']);
        $this->assertEquals(-5542, collect($differences)->firstWhere('metric', 'IP revenue')['published_difference']);
        $this->putJson(self::BASE.'reconciliation/'.$row['id'].$period, ['status' => 'Reconciled'])->assertUnprocessable();
    }

    public function test_local_bill_adjustments_visits_and_tenders(): void
    {
        $u = $this->admin();
        $base = ['tenant_id' => $u->tenant_id, 'branch' => 'oragadam', 'bill_date' => self::DAY, 'patient_id' => 'synthetic', 'visit_id' => 'visit-test', 'patient_type' => 'OP', 'service_type' => 'Consultation'];
        foreach ([['Sale', 100], ['Sale', 50], ['Refund', 20], ['Cancelled', 900]] as [$status,$amount]) {
            DB::table('bill_items')->insert($base + ['status' => $status, 'amount' => $amount, 'net_amount' => $amount]);
        }
        foreach ([40, 60] as $value) {
            DB::table('cashier_collections')->insert(['tenant_id' => $u->tenant_id, 'branch' => 'oragadam', 'collection_date' => self::DAY, 'transaction_type' => 'Synthetic receipt', 'receipt_no' => 'test-receipt', 'paid_amount' => $value]);
        }
        $contract = ['tenant_id' => $u->tenant_id, 'branch' => 'oragadam', 'day' => self::DAY, 'approval_reference' => 'synthetic only', 'refund_basis' => 'positive_magnitude',
            'sources' => ['billing', 'receipts'], 'receipt_types' => ['Synthetic receipt']];
        $rows = collect(iterator_to_array((new VerifiedLocalExtract)->entries($u->tenant_id, 'oragadam', self::DAY, $contract), false));
        $this->assertEquals(130, $rows->where('metric', 'net_revenue')->sum('value'));
        $this->assertEquals(1, $rows->where('metric', 'op_volume')->sum('value'));
        $this->assertEquals(100, $rows->where('metric', 'collections')->sum('value'));
    }

    public function test_approved_day_import_keeps_revisions_and_invalidates_report_cache(): void
    {
        $user = $this->admin();
        $id = $this->branch($user);
        $this->postJson(self::BASE.'mappings/speciality'.self::PERIOD, ['branch_id' => $id, 'source' => 'Test code', 'label' => 'Test orthopaedics', 'effective_from' => self::DAY])->assertCreated();
        $dir = tempnam(sys_get_temp_dir(), 'brm-test-');
        $entry = ['tenant_id' => $user->tenant_id, 'branch' => 'oragadam', 'day' => self::DAY, 'metric' => 'net_revenue', 'source_record' => 'test-document-line',
            'entity' => 'test-clinic', 'department' => 'test-ward', 'speciality' => 'Test code', 'patient_category' => 'IP', 'revenue_category' => 'test-service'];
        try {
            foreach ([100, 75] as $value) {
                file_put_contents($dir, json_encode([$entry + ['value' => $value]]));
                $this->artisan('brm:load-day', ['tenant' => $user->tenant_id, 'branch' => 'oragadam', 'day' => self::DAY, 'revision' => 'test-'.$value, 'verifier' => $user->id, '--extract' => $dir])->assertSuccessful();
                $this->getJson(self::BASE.'specialities'.self::PERIOD)->assertOk()->assertJsonPath('data.metrics.net_revenue', $value)->assertJsonPath('data.groups.0.name', 'Test orthopaedics');
            }
            $this->assertEquals(2, DB::table('brm_batches')->where('branch_id', $id)->where('day', self::DAY)->count());
            $this->assertEquals(1, DB::table('brm_batches')->where('branch_id', $id)->where('day', self::DAY)->where('current', true)->count());
            $this->getJson(self::BASE.'evidence'.self::PERIOD)->assertJsonPath('data.0.revision', 'test-75');
        } finally {
            unlink($dir);
        }
    }

    public function test_cross_tenant_workflow_ids_and_client_scope_do_not_grant_access(): void
    {
        $admin = $this->admin();
        $meeting = $this->postJson(self::BASE.'meetings'.self::PERIOD, ['meeting_date' => self::DAY, 'branch_id' => $this->branch($admin), 'title' => 'Tenant A synthetic meeting'])->assertCreated()->json('id');
        $action = $this->postJson(self::BASE.'brm-actions'.self::PERIOD, ['meeting_id' => $meeting, 'title' => 'Synthetic', 'owner_id' => $admin->id, 'due_date' => self::DAY, 'status' => 'Pending'])->assertCreated()->json('id');
        $other = Tenant::create(['name' => 'Synthetic isolated tenant', 'slug' => 'isolated-test', 'is_active' => true]);
        $user = User::factory()->create(['tenant_id' => $other->id]);
        $user->roles()->sync($admin->roles()->pluck('roles.id'));
        $user->clearPermissionCache();
        $this->actingAs($user)->getJson(self::BASE."brm-actions/$action?from=2026-09-01&to=2026-09-30&tenant=".$admin->tenant_id)->assertNotFound();
    }

    public function test_multiple_procedures_and_duplicate_admission_rows(): void
    {
        $u = $this->admin();
        $scope = ['tenant_id' => $u->tenant_id, 'branch' => 'oragadam', 'admission_no' => 'synthetic-A', 'status' => 'Completed'];
        foreach (['procedure A', 'procedure B'] as $name) {
            DB::table('surgeries')->insert($scope + ['surgery_date' => self::DAY, 'surgery_start' => self::DAY.' 09:00:00', 'surgery_name' => $name]);
        }
        foreach ([1, 2] as $duplicate) {
            DB::table('ip_admissions')->insert($scope + ['admission_date' => self::DAY, 'discharge_date' => self::DAY.' 19:00:00', 'actual_los' => 1]);
        }
        $contract = ['tenant_id' => $u->tenant_id, 'branch' => 'oragadam', 'day' => self::DAY, 'sources' => ['ip', 'surgery'],
            'approval_reference' => 'synthetic only', 'case_key' => ['admission_no', 'surgery_start'], 'ip_statuses' => ['Completed'], 'completed_surgery_statuses' => ['Completed']];
        $rows = collect(iterator_to_array((new VerifiedLocalExtract)->entries($u->tenant_id, 'oragadam', self::DAY, $contract), false));
        foreach (['ip_volume', 'discharges', 'surgeries', 'stay_days'] as $metric) {
            $this->assertEquals(1, $rows->where('metric', $metric)->sum('value'));
        }
    }
}
