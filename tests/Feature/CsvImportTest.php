<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\ImportLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CsvImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_individual_bill_csv_import_runs_without_worker_and_skips_existing_rows(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $upload = fn ($row) => $this->post('/api/v1/mis/oragadam/upload-single', [
            'date' => '2026-01-02',
            'bill_file' => UploadedFile::fake()->createWithContent('bill.csv',
                "Bill No,UHID,Bill / Refund Creation Date Time,Amount,Net Amount\n".$row),
        ], ['Accept' => 'application/json']);

        $upload('TEST-1,TEST-U,"02/01/2026, 09:30 am",100,0')
            ->assertOk()->assertJsonPath('queued', false)->assertJsonPath('imported.bill_items', 1);
        $upload('TEST-1,TEST-U,"02/01/2026, 09:30 am",100,0')
            ->assertOk()->assertJsonPath('imported.bill_items', 0)->assertJsonPath('logs.bill.skipped', 1);
        $upload('TEST-2,TEST-U,invalid,50,50')->assertUnprocessable()->assertJsonPath('success', false);
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('bill_items', 1);
        $this->assertDatabaseHas('bill_items', [
            'tenant_id' => $user->tenant_id, 'bill_no' => 'TEST-1', 'branch' => 'oragadam', 'net_amount' => 0,
        ]);
    }

    public function test_batch_upload_finishes_with_database_queue_configured(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);

        $admin = User::factory()->admin()->create();
        $date = '2026-01-02';
        $csv = UploadedFile::fake()->createWithContent('bill.csv',
            "Bill No,UHID,Bill / Refund Creation Date Time,Amount\nBILL-1,TEST-U,{$date},100\n");
        $cashier = UploadedFile::fake()->createWithContent('cashier.csv',
            "Receipt No,Receipt Date Time,Paid Amount\nRECEIPT-1,{$date},100\n");

        $response = $this->actingAs($admin)->post("/api/v1/mis/oragadam/upload", [
            'date' => $date,
            'bill_file' => $csv,
            'cashier_file' => $cashier,
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('queued', false)
            ->assertJsonPath('imported.bill_items', 1)
            ->assertJsonPath('imported.cashier_collections', 1);
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('import_logs', 2);
    }

    public function test_large_csv_is_imported_across_chunks_before_responding(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        $admin = User::factory()->admin()->create();
        $csv = "\xEF\xBB\xBFBill No,UHID,Bill / Refund Creation Date Time,Quantity,Amount,Net Amount,Patient Name\r\n";
        for ($row = 1; $row <= 1001; $row++) {
            $csv .= "TEST-{$row},TEST-U,\"02/01/2026, 09:30 am\",2,100,0,\"Test\r\nPatient\"\r\n";
        }

        $this->actingAs($admin)->post('/api/v1/mis/oragadam/upload-single', [
            'date' => '2026-01-02',
            'bill_file' => UploadedFile::fake()->createWithContent('bill.csv', $csv),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('queued', false)
            ->assertJsonPath('imported.bill_items', 1001);

        Queue::assertNothingPushed();
        $this->getJson('/api/v1/mis/oragadam/import-status')->assertOk()
            ->assertJsonPath('data.bill_items.status', 'success')
            ->assertJsonPath('data.bill_items.rows', 1001);
        $this->assertDatabaseCount('import_logs', 1);
        $this->assertDatabaseHas('bill_items', [
            'tenant_id' => $admin->tenant_id, 'bill_no' => 'TEST-1001', 'quantity' => 2, 'net_amount' => 0,
        ]);
    }

    #[DataProvider('nonBillingReports')]
    public function test_individual_import_skips_overlap_and_rolls_back_only_new_rows(string $type, string $table, string $header, string $old, string $new): void
    {
        $date = '2026-01-02';
        $this->actingAs(User::factory()->admin()->create());
        $upload = fn (string $rows) => $this->post('/api/v1/mis/chromepet/upload-single', [
            'date' => $date,
            $type.'_file' => UploadedFile::fake()->createWithContent("{$type}.csv", $header."\n".$rows),
        ], ['Accept' => 'application/json']);

        $upload($old)->assertOk()->assertJsonPath("logs.{$type}.inserted", 1);
        $originalId = DB::table($table)->value('id');
        $upload($old."\n".$new)->assertOk()->assertJsonPath("logs.{$type}.inserted", 1)
            ->assertJsonPath("logs.{$type}.skipped", 1);
        $logId = ImportLog::where('report_type', $type)->latest('id')->firstOrFail()->id;
        $upload($old."\n".$new)->assertOk()->assertJsonPath("logs.{$type}.inserted", 0)
            ->assertJsonPath("logs.{$type}.skipped", 2);
        $this->assertDatabaseCount($table, 2);
        $this->deleteJson("/api/v1/mis/import-logs/{$logId}")->assertOk();
        $this->assertDatabaseCount($table, 1);
        $this->assertDatabaseHas($table, ['id' => $originalId]);
    }

    public static function nonBillingReports(): array
    {
        return [
            'cashier' => ['cashier', 'cashier_collections', 'Receipt No,Receipt Date Time,Paid Amount', 'RECEIPT-1,2026-01-02,100', 'RECEIPT-2,2026-01-02,50'],
            'package' => ['package', 'package_consumptions', 'Bill No,Bill Date Time,Package Service Type,Package Service Item,Service Item Amount', 'BILL-1,2026-01-02,Pharmacy,ITEM-1,100', 'BILL-1,2026-01-02,Pharmacy,ITEM-2,100'],
            'surgery' => ['surgery', 'surgeries', 'Admission No,Surgery Name,Surgery Start Date and Time', 'TEST-1,Procedure A,2026-01-02 10:00:00', 'TEST-1,Procedure B,2026-01-02 10:00:00'],
            'ip' => ['ip', 'ip_admissions', 'Admission No,Admission Date Time,UHID', 'PH/IP/TEST-1,2026-01-02,TEST-U', 'PH/IP/TEST-2,2026-01-02,TEST-U'],
            'er' => ['er', 'er_admissions', 'Admission No,Admission Date Time,UHID', 'PH/ER/TEST-1,2026-01-02,TEST-U', 'PH/ER/TEST-2,2026-01-02,TEST-U'],
        ];
    }
}
