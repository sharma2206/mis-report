<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ImportBrmReferences extends Command
{
    protected $signature = 'brm:import-pilot-references {tenant}';

    protected $description = 'Import the published Oragadam pilot controls into the separate reconciliation register';

    public function handle(): int
    {
        if (DB::getDefaultConnection() === 'hims') {
            throw new \LogicException('Select the local reporting database.');
        }
        $tenant = $this->argument('tenant');
        $branch = DB::table('branches')->where('tenant_id', $tenant)->where('key', 'oragadam')->firstOrFail();
        $book = IOFactory::load(base_path('docs/brm-closure/oragadam-pilot.xlsx'));
        $sheet = $book->getSheetByName('Reconciliation');
        DB::transaction(function () use ($branch, $tenant, $sheet) {
            for ($i = 2; $i <= $sheet->getHighestDataRow(); $i++) {
                $cell = fn ($column) => $sheet->getCell($column.$i)->getValue();
                $key = ['tenant_id' => $tenant, 'branch_id' => $branch->id, 'period_from' => $cell('A'), 'period_to' => $cell('B'), 'metric' => $cell('E'), 'definition' => $cell('D')];
                if (DB::table('brm_reconciliations')->where($key)->exists()) {
                    continue;
                }
                DB::table('brm_reconciliations')->insert($key + ['reference' => $cell('G'), 'reference_value' => $cell('H'), 'owner' => $cell('P'),
                    'status' => 'Pending Source Data', 'approval_status' => 'Pending', 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        $this->info('Reference controls recorded separately from reporting facts.');

        return self::SUCCESS;
    }
}
