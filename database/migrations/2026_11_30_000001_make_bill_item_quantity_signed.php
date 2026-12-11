<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('bill_items')->where('quantity', '>', 2147483647)->exists()) {
            throw new RuntimeException('Bill quantities exceed the signed INT range.');
        }

        Schema::table('bill_items', function (Blueprint $table): void {
            $table->integer('quantity')->default(1)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('bill_items')->where('quantity', '<', 0)->exists()) {
            throw new RuntimeException('Cannot restore unsigned bill quantities while negative quantities exist.');
        }

        Schema::table('bill_items', function (Blueprint $table): void {
            $table->unsignedInteger('quantity')->default(1)->change();
        });
    }
};
