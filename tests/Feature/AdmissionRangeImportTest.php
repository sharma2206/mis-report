<?php

namespace Tests\Feature;

use App\Models\ImportLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AdmissionRangeImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_ip_reimport_updates_discharge_without_duplicate_admissions(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $header = "Admission No,Admission Date Time,IP Conversion Date Time,Status,Discharge Date And Time,Discharge Type,Actual L.O.S (In days)\n";
        $upload = fn (string $row, array $extra = []) => $this->post('/api/v1/mis/chromepet/admission-range', [
            'file' => UploadedFile::fake()->createWithContent('ip.csv', $header.$row),
            ...$extra,
        ], ['Accept' => 'application/json']);

        $admitted = "PH/IP/001,2026-01-02,,Admitted,,,\n";
        $discharged = "PH/IP/001,2026-01-02,,Discharged,2026-01-04,Planned,2.125\n";
        $preview = $upload($admitted)->assertOk();
        $upload($admitted, ['confirm' => '1', 'approval' => $preview->json('approval')])->assertOk();
        $preview = $upload($discharged)->assertOk()->assertJsonPath('days.0.updated', 1)
            ->assertJsonPath('days.0.new', 0)->assertJsonPath('days.0.duplicates', 0);
        $this->assertDatabaseHas('ip_admissions', ['admission_no' => 'PH/IP/001', 'discharge_date' => null]);
        $upload($discharged, ['confirm' => '1', 'approval' => $preview->json('approval')])->assertOk();
        $this->assertDatabaseCount('ip_admissions', 1);
        $this->assertDatabaseHas('ip_admissions', ['admission_no' => 'PH/IP/001', 'discharge_date' => '2026-01-04 00:00:00']);
        $this->getJson('/api/v1/mis/chromepet/2026-01-04')->assertOk()
            ->assertJsonPath('data.volume.ftd.admission', 0)
            ->assertJsonPath('data.volume.ftd.discharge', 1)
            ->assertJsonPath('data.volume.mtd.admission', 1)
            ->assertJsonPath('data.volume.mtd.discharge', 1);
        $upload($discharged)->assertOk()->assertJsonPath('days.0.duplicates', 1);
        $upload($admitted)->assertOk()->assertJsonPath('days.0.duplicates', 1);

        $log = ImportLog::where('report_type', 'ip')->latest('id')->firstOrFail();
        $this->deleteJson("/api/v1/mis/import-logs/{$log->id}")->assertOk();
        $this->assertDatabaseHas('ip_admissions', ['admission_no' => 'PH/IP/001', 'discharge_date' => null]);
    }

    public function test_invalid_widths_are_summarized_without_record_values(): void
    {
        $csv = "Refund No/Receipt No,Receipt/Refund Date Time,Settlement Date,Paid Amount,Cash\n"
            .str_repeat("PRIVATE-TEST,2026-01-01,2026-01-01,12\n", 36);
        $response = $this->actingAs(User::factory()->admin()->create())
            ->post('/api/v1/mis/chromepet/cashier-range', [
                'file' => UploadedFile::fake()->createWithContent('cashier.csv', $csv),
            ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonCount(1, 'errors.file');
        $this->assertStringContainsString('36 CSV record(s) differ from the expected 5 columns', $response->json('errors.file.0'));
        $this->assertStringNotContainsString('PRIVATE-TEST', $response->getContent());
        $this->assertDatabaseCount('cashier_collections', 0);
    }

    public function test_cashier_range_imports_each_receipt_date_and_preserves_other_dates(): void
    {
        $admin = User::factory()->admin()->create();
        \App\Models\CashierCollection::create([
            'tenant_id' => $admin->tenant_id,
            'branch' => 'chromepet',
            'collection_date' => '2026-01-02',
            'receipt_no' => 'KEEP',
            'paid_amount' => 50,
        ]);
        $csv = "Refund No/Receipt No,Receipt/Refund Date Time,Settlement Date,Paid Amount,Cash\n"
            ."TEST-1,\"03/01/2026, 09:00 am\",2026-01-02,100,100\n"
            ."TEST-2,\"04/01/2026, 10:00 am\",2026-01-02,-25,-25\n"
            ."\nTotal Collection,100\n\nCash,100\n\nRefund,25\n\nCash,25\n\nNet Collection,75\n\nCash,75\n\nAR: Total Collection,0\n\nCompany: Net Collection,0\n";
        $submit = fn (array $extra = []) => $this->actingAs($admin)->post('/api/v1/mis/chromepet/cashier-range', [
            'file' => UploadedFile::fake()->createWithContent('cashier.csv', $csv),
            ...$extra,
        ], ['Accept' => 'application/json']);

        $preview = $submit()->assertOk()
            ->assertJsonPath('type', 'cashier')
            ->assertJsonPath('days.0.date', '2026-01-03')
            ->assertJsonPath('days.0.incoming', 1)
            ->assertJsonPath('days.1.date', '2026-01-04')
            ->assertJsonPath('days.1.incoming', 1)
            ->assertJsonCount(2, 'days');
        $this->assertDatabaseCount('cashier_collections', 1);

        $submit(['confirm' => '1', 'approval' => $preview->json('approval')])->assertOk();
        $this->assertDatabaseCount('cashier_collections', 3);
        $this->assertDatabaseHas('cashier_collections', ['collection_date' => '2026-01-02', 'receipt_no' => 'KEEP']);
        $this->assertDatabaseHas('cashier_collections', ['collection_date' => '2026-01-04', 'receipt_no' => 'TEST-2', 'paid_amount' => -25]);
        $this->assertDatabaseHas('import_logs', [
            'report_type' => 'cashier', 'report_date' => '2026-01-04', 'rows_imported' => 1, 'status' => 'success',
        ]);
        $retry = $submit()->assertOk()->assertJsonPath('days.0.new', 0)->assertJsonPath('days.1.duplicates', 1);
        $submit(['confirm' => '1', 'approval' => $retry->json('approval')])->assertOk();
        $this->assertDatabaseCount('cashier_collections', 3);
    }

    public function test_cashier_range_rejects_truncated_transaction_rows_even_with_summary(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $header = "Refund No/Receipt No,Receipt/Refund Date Time,Paid Amount,Cash\n";
        $transaction = "TEST-1,\"03/01/2026, 09:00 am\",100,100\n";
        $footer = "\nTotal Collection,100\nCash,100\n";

        foreach ([$transaction."BAD-1,20\n".$footer, $transaction.$footer."BAD-2,20\n"] as $rows) {
            $this->post('/api/v1/mis/chromepet/cashier-range', [
                'file' => UploadedFile::fake()->createWithContent('cashier.csv', $header.$rows),
            ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');
        }
        $this->assertDatabaseCount('cashier_collections', 0);
    }

    public function test_bill_range_appends_new_lines_and_preserves_existing_rows(): void
    {
        $admin = User::factory()->admin()->create();
        foreach (['2026-01-02', '2026-01-03', '2026-01-04'] as $index => $date) {
            \App\Models\BillItem::create([
                'tenant_id' => $admin->tenant_id, 'branch' => 'chromepet', 'bill_date' => $date, 'bill_no' => "OLD-{$index}",
                'patient_id' => 'TEST-U', 'uhid' => 'TEST-U', 'service_type' => 'Consultation',
                'amount' => 100, 'net_amount' => 90, 'discount_amount' => 10,
            ]);
        }
        $csv = "Bill No,UHID,Bill Date Time,Bill / Refund Creation Date Time,Quantity,Amount,Net Amount,Service Request Id\n"
            ."NEW-2,TEST-U,2026-01-01,\"03/01/2026, 10:00 am\",2,120,110,ORDER-2\n"
            ."OLD-0,TEST-U,2026-01-01,\"02/01/2026, 10:00 am\",1,100,90,ORDER-1\n"
            ."NEW-1,TEST-U,2026-01-01,\"02/01/2026, 10:00 am\",-1,-100,-90,ORDER-1\n";
        $submit = fn (array $extra = [], ?string $data = null) => $this->actingAs($admin)->post('/api/v1/mis/chromepet/bill-range', [
            'file' => UploadedFile::fake()->createWithContent('bill.csv', $data ?? $csv)->size(36317),
            ...$extra,
        ], ['Accept' => 'application/json']);

        $preview = $submit()->assertOk()
            ->assertJsonPath('type', 'bill_items')
            ->assertJsonPath('days.0.date', '2026-01-02')
            ->assertJsonPath('days.0.incoming', 2)
            ->assertJsonPath('days.0.new', 1)
            ->assertJsonPath('days.0.duplicates', 1)
            ->assertJsonPath('days.0.replace', 0)
            ->assertJsonPath('days.1.date', '2026-01-03');
        $this->assertDatabaseCount('bill_items', 3);

        $confirmation = ['confirm' => '1', 'approval' => $preview->json('approval')];
        $submit($confirmation, str_replace('NEW-2', 'OTHER-BILL', $csv))->assertConflict();
        $this->assertDatabaseCount('bill_items', 3);
        $submit($confirmation)->assertOk();
        $this->assertDatabaseCount('bill_items', 5);
        $this->assertDatabaseHas('bill_items', ['bill_no' => 'OLD-0']);
        $this->assertDatabaseHas('bill_items', ['bill_no' => 'OLD-1']);
        $this->assertDatabaseHas('bill_items', ['bill_date' => '2026-01-04', 'bill_no' => 'OLD-2']);
        $this->assertDatabaseHas('bill_items', ['bill_date' => '2026-01-02', 'bill_no' => 'NEW-1', 'quantity' => -1]);
        $this->assertDatabaseHas('import_logs', [
            'report_type' => 'bill_items', 'report_date' => '2026-01-02', 'rows_imported' => 1, 'rows_skipped' => 1, 'status' => 'success',
        ]);
        $logId = ImportLog::where('report_date', '2026-01-02')->firstOrFail()->id;
        $submit($confirmation)->assertConflict();
        $retry = $submit()->assertOk()->assertJsonPath('days.0.new', 0)->assertJsonPath('days.1.new', 0);
        $submit(['confirm' => '1', 'approval' => $retry->json('approval')])->assertOk();
        $this->assertDatabaseCount('bill_items', 5);

        $this->deleteJson("/api/v1/mis/import-logs/{$logId}")->assertOk();
        $this->assertDatabaseCount('bill_items', 4);
        $this->assertDatabaseHas('bill_items', ['bill_no' => 'OLD-0']);
        $this->assertDatabaseMissing('bill_items', ['bill_no' => 'NEW-1']);
    }

    public function test_surgery_range_keeps_existing_rows_and_preserves_multiple_procedures(): void
    {
        $admin = User::factory()->admin()->create();
        foreach (['2026-01-02', '2026-01-03', '2026-01-04'] as $day) {
            \App\Models\Surgery::create([
                'tenant_id' => $admin->tenant_id,
                'branch' => 'oragadam',
                'surgery_date' => $day,
                'surgery_name' => 'Original procedure',
            ]);
        }
        $csv = "Surgery Name,Admission No,Surgery Booking Date and Time,Surgery Start Date and Time,Surgery Scheduled Date Time\n"
            ."First procedure,TEST-1,2026-01-01,\"02/01/2026, 08:00 am\",\n"
            ."Second procedure,TEST-1,2026-01-01,\"02/01/2026, 10:00 am\",\n"
            ."Third procedure,TEST-2,2026-01-01,,\"03/01/2026, 10:00 am\"\n";
        $submit = fn (array $extra = []) => $this->actingAs($admin)->post('/api/v1/mis/oragadam/surgery-range', [
            'file' => UploadedFile::fake()->createWithContent('surgery.csv', $csv),
            ...$extra,
        ], ['Accept' => 'application/json']);

        $preview = $submit()->assertOk()
            ->assertJsonPath('type', 'surgery')
            ->assertJsonPath('days.0.date', '2026-01-02')
            ->assertJsonPath('days.0.incoming', 2)
            ->assertJsonPath('days.0.new', 2)
            ->assertJsonPath('days.0.replace', 0)
            ->assertJsonPath('days.1.date', '2026-01-03');
        $this->assertDatabaseCount('surgeries', 3);

        $submit(['confirm' => '1', 'approval' => $preview->json('approval')])->assertOk();
        $this->assertDatabaseCount('surgeries', 6);
        $this->assertDatabaseHas('surgeries', ['surgery_date' => '2026-01-02', 'surgery_name' => 'Original procedure']);
        $this->assertDatabaseHas('surgeries', ['surgery_date' => '2026-01-02', 'surgery_name' => 'Second procedure']);
        $this->assertDatabaseHas('surgeries', ['surgery_date' => '2026-01-04', 'surgery_name' => 'Original procedure']);
        $submit()->assertOk()->assertJsonPath('days.0.new', 0)->assertJsonPath('days.0.duplicates', 2);
    }

    public function test_package_range_skips_previously_imported_pharmacy_lines(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $header = "Bill No,Bill Date Time,Package Service Type,Package Service Item,Service Item Amount\n";
        $old = "BILL-1,2026-01-02,Pharmacy,ITEM-1,100\n";
        $this->post('/api/v1/mis/chromepet/upload-single', [
            'date' => '2026-01-02',
            'package_file' => UploadedFile::fake()->createWithContent('package.csv', $header.$old),
        ], ['Accept' => 'application/json'])->assertOk();

        $upload = fn (array $extra = []) => $this->post('/api/v1/mis/chromepet/package-range', [
            'file' => UploadedFile::fake()->createWithContent('package.csv',
                $header.$old."BILL-2,2026-01-03,Pharmacy,ITEM-2,200\nBILL-2,2026-01-03,Laboratory,ITEM-3,300\n")->size(36317),
            ...$extra,
        ], ['Accept' => 'application/json']);
        $preview = $upload()->assertOk()->assertJsonPath('days.0.duplicates', 1)->assertJsonPath('days.1.new', 1);
        $upload(['confirm' => '1', 'approval' => $preview->json('approval')])->assertOk();
        $this->assertDatabaseCount('package_consumptions', 2);
    }

    public function test_oragadam_prefixes_accept_multi_day_ip_and_er_previews(): void
    {
        $this->preview('oragadam', 'PH/IP/ORG/')
            ->assertOk()
            ->assertJsonPath('branch', 'oragadam')
            ->assertJsonPath('type', 'ip')
            ->assertJsonPath('days.0.date', '2026-01-02')
            ->assertJsonPath('days.1.date', '2026-01-03');

        $this->preview('oragadam', 'PH/ER/ORG/', 'er')
            ->assertOk()
            ->assertJsonPath('type', 'er')
            ->assertJsonCount(2, 'days');
    }

    public function test_missing_and_mismatched_prefixes_have_one_file_error(): void
    {
        config([
            'imports.admission_prefixes.oragadam.ip' => null,
            'imports.admission_prefixes.chromepet.ip' => 'PH/IP/',
        ]);

        $this->preview('oragadam', 'TEST/IP/')
            ->assertUnprocessable()
            ->assertJsonCount(1, 'errors.file')
            ->assertJsonPath('errors.file.0', 'Multi-day IP imports for Oragadam require a configured admission number prefix. Ask your administrator to set the approved HIMS prefix.');

        config(['imports.admission_prefixes.oragadam.ip' => 'PH/IP/ORG/']);

        $this->preview('chromepet', 'PH/IP/ORG/')
            ->assertUnprocessable()
            ->assertJsonCount(1, 'errors.file')
            ->assertJsonPath('errors.file.0', '2 CSV record(s), starting at record 2, do not match the admission number mapping for Chromepet IP (PH/IP/). Check the selected branch and report type.');

        $this->preview('chromepet', 'PH/IP/')->assertOk();
    }

    private function preview(string $branch, string $prefix, string $type = 'ip')
    {
        $typeHeader = $type === 'ip' ? 'IP Conversion Date Time' : 'Arrival Time';
        $csv = "Admission No,Admission Date Time,{$typeHeader}\n"
            ."{$prefix}001,2026-01-02,\n"
            ."{$prefix}002,2026-01-03,\n";

        return $this->actingAs(User::factory()->admin()->create())
            ->post("/api/v1/mis/{$branch}/admission-range", [
                'file' => UploadedFile::fake()->createWithContent("{$type}.csv", $csv),
            ], ['Accept' => 'application/json']);
    }
}
