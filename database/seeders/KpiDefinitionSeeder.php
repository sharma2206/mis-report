<?php

namespace Database\Seeders;

use App\Models\KpiDefinition;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

class KpiDefinitionSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->where('slug', env('DEVELOPMENT_TENANT_SLUG', 'default'))->firstOrFail();
        $rows = [
            ['NET_REVENUE', 'Net Revenue', 'bill', 'revenue', 'currency'],
            ['PHARMACY_REVENUE', 'Pharmacy Revenue', 'bill', 'pharmacy_revenue', 'currency'],
            ['CASH_COLLECTION', 'Cash Collection', 'cashier', 'cash_collection', 'currency'],
            ['PACKAGE_REVENUE', 'Package Revenue', 'package', 'package_revenue', 'currency'],
            ['OP_COUNT', 'OP Visits', 'bill', 'op_count', 'number'],
            ['IP_ADMISSIONS', 'IP Admissions', 'ip', 'ip_count', 'number'],
            ['DISCHARGES', 'Discharges', 'ip', 'discharges', 'number'],
            ['ER_COUNT', 'ER Visits', 'er', 'er_count', 'number'],
            ['BEDS_OCCUPIED', 'Beds Occupied', 'ip', 'beds_occupied', 'number'],
            ['OCCUPANCY', 'Occupancy', 'ip', 'occupancy', 'percent'],
        ];

        foreach ($rows as $order => [$code, $name, $source, $calculator, $format]) {
            KpiDefinition::withoutGlobalScopes()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'code' => $code],
                compact('name', 'source', 'calculator', 'format') + ['is_active' => true, 'sort_order' => ($order + 1) * 10],
            );
        }
    }
}
