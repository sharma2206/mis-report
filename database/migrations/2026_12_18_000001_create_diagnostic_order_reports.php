<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['lab_orders', 'radiology_orders'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->string('branch', 50);
                $table->date('order_date');
                $table->unsignedBigInteger('import_log_id')->index();
                $table->string('identity', 64);
                $table->string('fingerprint', 64);
                foreach (['uhid', 'accession_no', 'order_no', 'service_name', 'service_code', 'profile_code',
                    'patient_type', 'gender', 'age', 'department', 'sub_department', 'ordering_department',
                    'doctor', 'payer_name', 'payer_group', 'stage', 'status', 'outsource', 'insource',
                    'sample_type', 'machine_name', 'room_name', 'collection_mode', 'booking_source', 'tat_delay'] as $column) {
                    $table->string($column, 255)->nullable();
                }
                foreach (['booked_at', 'collected_at', 'dispatched_at', 'acknowledged_at', 'processed_at',
                    'checkin_at', 'scan_in_at', 'scan_out_at', 'result_at', 'verified_at', 'uploaded_at'] as $column) {
                    $table->dateTime($column)->nullable();
                }
                $table->unsignedInteger('tat_minutes')->nullable();
                $table->unsignedInteger('processing_minutes')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['tenant_id', 'branch', 'order_date']);
                $table->index(['tenant_id', 'branch', 'identity']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('radiology_orders');
        Schema::dropIfExists('lab_orders');
    }
};
