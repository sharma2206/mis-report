<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AdmissionRangeImportTest extends TestCase
{
    use RefreshDatabase;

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
        $csv = "Refund No/Receipt No,Receipt/Refund Date Time,Settlement Date,Paid Amount\n"
            ."TEST-1,\"03/01/2026, 09:00 am\",2026-01-02,100\n"
            ."TEST-2,\"04/01/2026, 10:00 am\",2026-01-02,-25\n";
        $submit = fn (array $extra = []) => $this->actingAs($admin)->post('/api/v1/mis/chromepet/cashier-range', [
            'file' => UploadedFile::fake()->createWithContent('cashier.csv', $csv),
            ...$extra,
        ], ['Accept' => 'application/json']);

        $preview = $submit()->assertOk()
            ->assertJsonPath('type', 'cashier')
            ->assertJsonPath('days.0.date', '2026-01-03')
            ->assertJsonPath('days.1.date', '2026-01-04');
        $this->assertDatabaseCount('cashier_collections', 1);

        $submit(['confirm' => '1', 'approval' => $preview->json('approval')])->assertOk();
        $this->assertDatabaseCount('cashier_collections', 3);
        $this->assertDatabaseHas('cashier_collections', ['collection_date' => '2026-01-02', 'receipt_no' => 'KEEP']);
        $this->assertDatabaseHas('cashier_collections', ['collection_date' => '2026-01-04', 'receipt_no' => 'TEST-2', 'paid_amount' => -25]);
        $this->assertDatabaseHas('import_logs', [
            'report_type' => 'cashier', 'report_date' => '2026-01-04', 'rows_imported' => 1, 'status' => 'success',
        ]);
    }

    public function test_bill_range_uses_bill_creation_dates_and_replaces_only_confirmed_days(): void
    {
        $admin = User::factory()->admin()->create();
        foreach (['2026-01-02', '2026-01-03', '2026-01-04'] as $index => $date) {
            \App\Models\BillItem::create([
                'tenant_id' => $admin->tenant_id, 'branch' => 'chromepet', 'bill_date' => $date, 'bill_no' => "OLD-{$index}",
                'patient_id' => 'TEST-U', 'service_type' => 'Consultation',
            ]);
        }
        $csv = "Bill No,UHID,Bill Date Time,Bill / Refund Creation Date Time,Quantity,Amount,Net Amount\n"
            ."NEW-2,TEST-U,2026-01-01,\"03/01/2026, 10:00 am\",2,120,110\n"
            ."NEW-1,TEST-U,2026-01-01,\"02/01/2026, 10:00 am\",1,100,90\n"
            ."NEW-1,TEST-U,2026-01-01,\"02/01/2026, 10:00 am\",-1,-100,-90\n";
        $submit = fn (array $extra = [], ?string $data = null) => $this->actingAs($admin)->post('/api/v1/mis/chromepet/bill-range', [
            'file' => UploadedFile::fake()->createWithContent('bill.csv', $data ?? $csv),
            ...$extra,
        ], ['Accept' => 'application/json']);

        $preview = $submit()->assertOk()
            ->assertJsonPath('type', 'bill_items')
            ->assertJsonPath('days.0.date', '2026-01-02')
            ->assertJsonPath('days.0.incoming', 2)
            ->assertJsonPath('days.0.replace', 1)
            ->assertJsonPath('days.1.date', '2026-01-03');
        $this->assertDatabaseCount('bill_items', 3);

        $confirmation = ['confirm' => '1', 'approval' => $preview->json('approval')];
        $submit($confirmation, str_replace('NEW-2', 'OTHER-BILL', $csv))->assertConflict();
        $this->assertDatabaseCount('bill_items', 3);
        $submit($confirmation)->assertOk();
        $this->assertDatabaseCount('bill_items', 4);
        $this->assertDatabaseMissing('bill_items', ['bill_no' => 'OLD-0']);
        $this->assertDatabaseMissing('bill_items', ['bill_no' => 'OLD-1']);
        $this->assertDatabaseHas('bill_items', ['bill_date' => '2026-01-04', 'bill_no' => 'OLD-2']);
        $this->assertDatabaseHas('bill_items', ['bill_date' => '2026-01-02', 'bill_no' => 'NEW-1', 'quantity' => -1]);
        $this->assertDatabaseHas('import_logs', [
            'report_type' => 'bill_items', 'report_date' => '2026-01-02', 'rows_imported' => 2, 'status' => 'success',
        ]);
    }

    public function test_surgery_range_replaces_only_confirmed_dates_and_preserves_multiple_procedures(): void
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
            ->assertJsonPath('days.0.replace', 1)
            ->assertJsonPath('days.1.date', '2026-01-03');
        $this->assertDatabaseCount('surgeries', 3);

        $submit(['confirm' => '1', 'approval' => $preview->json('approval')])->assertOk();
        $this->assertDatabaseCount('surgeries', 4);
        $this->assertDatabaseMissing('surgeries', ['surgery_date' => '2026-01-02', 'surgery_name' => 'Original procedure']);
        $this->assertDatabaseHas('surgeries', ['surgery_date' => '2026-01-02', 'surgery_name' => 'Second procedure']);
        $this->assertDatabaseHas('surgeries', ['surgery_date' => '2026-01-04', 'surgery_name' => 'Original procedure']);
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
