<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AdmissionRangeImportTest extends TestCase
{
    use RefreshDatabase;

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
