<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        'bill_items' => ['bill_date', 'bi_registration_cohort_idx'],
        'ip_admissions' => ['admission_date', 'ip_registration_cohort_idx'],
        'er_admissions' => ['admission_date', 'er_registration_cohort_idx'],
        'surgeries' => ['surgery_date', 'surgery_registration_cohort_idx'],
        'lab_orders' => ['order_date', 'lab_registration_cohort_idx'],
        'radiology_orders' => ['order_date', 'rad_registration_cohort_idx'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => [$date, $index]) {
            Schema::table($name, function (Blueprint $table) use ($date, $index) {
                $table->index(['tenant_id', 'branch', 'uhid', $date, 'deleted_at'], $index);
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $name => [, $index]) {
            Schema::table($name, fn (Blueprint $table) => $table->dropIndex($index));
        }
    }
};
