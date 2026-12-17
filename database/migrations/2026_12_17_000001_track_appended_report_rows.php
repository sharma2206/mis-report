<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['cashier_collections', 'package_consumptions', 'ip_admissions', 'er_admissions', 'surgeries'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->unsignedBigInteger('import_log_id')->nullable()->index();
            });
        }
        foreach (['ip_admissions', 'er_admissions'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->index(['tenant_id', 'branch', 'admission_no']);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropIndex(['import_log_id']);
                $table->dropColumn('import_log_id');
            });
        }
        foreach (['ip_admissions', 'er_admissions'] as $table) {
            Schema::table($table, fn (Blueprint $table) => $table->dropIndex(['tenant_id', 'branch', 'admission_no']));
        }
    }
};
