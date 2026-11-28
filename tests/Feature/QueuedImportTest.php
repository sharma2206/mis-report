<?php

namespace Tests\Feature;

use App\Jobs\ProcessCsvImportJob;
use App\Models\ImportLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QueuedImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_individual_bill_csv_import_runs_without_worker_and_preserves_data_on_invalid_replacement(): void
    {
        Storage::fake('local');
        config(['queue.default' => 'database', 'imports.process_inline' => true]);
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $upload = fn ($row) => $this->post('/api/v1/mis/oragadam/upload-single', [
            'date' => '2026-01-02',
            'bill_file' => UploadedFile::fake()->createWithContent('bill.csv',
                "Bill No,UHID,Bill / Refund Creation Date Time,Amount,Net Amount\n".$row),
        ], ['Accept' => 'application/json']);

        $upload('TEST-1,TEST-U,"02/01/2026, 09:30 am",100,0')
            ->assertOk()->assertJsonPath('queued', false)->assertJsonPath('imported.bill_items', 1);
        $upload('TEST-2,TEST-U,invalid,50,50')->assertUnprocessable()->assertJsonPath('success', false);
        $this->assertDatabaseHas('bill_items', [
            'tenant_id' => $user->tenant_id, 'bill_no' => 'TEST-1', 'branch' => 'oragadam', 'net_amount' => 0,
        ]);
    }

    public function test_upload_is_queued_when_the_queue_is_not_sync(): void
    {
        Storage::fake('local');
        Queue::fake();
        config(['queue.default' => 'database', 'imports.process_inline' => false]);

        $admin = User::factory()->admin()->create();
        $date = now()->toDateString();
        $csv = UploadedFile::fake()->create('bill.csv', 1, 'text/csv');
        $cashier = UploadedFile::fake()->create('cashier.csv', 1, 'text/csv');

        $response = $this->actingAs($admin)->post("/api/v1/mis/oragadam/upload", [
            'date' => $date,
            'bill_file' => $csv,
            'cashier_file' => $cashier,
        ], ['Accept' => 'application/json']);

        $response->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('queued', true);

        Queue::assertPushed(ProcessCsvImportJob::class, function (ProcessCsvImportJob $job) {
            return true;
        });

        $this->assertSame(2, ImportLog::where('status', 'processing')->count());
    }
}
