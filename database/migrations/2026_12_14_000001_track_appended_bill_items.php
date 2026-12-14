<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bill_items', function (Blueprint $table): void {
            $table->char('source_line_key', 64)->nullable();
            $table->unsignedBigInteger('import_log_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('bill_items', function (Blueprint $table): void {
            $table->dropIndex(['import_log_id']);
            $table->dropColumn(['source_line_key', 'import_log_id']);
        });
    }
};
