<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_registrations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('branch', 50);
            $table->date('registration_date');
            $table->dateTime('registered_at');
            $table->unsignedBigInteger('import_log_id')->index();
            $table->string('fingerprint', 64);
            $table->string('uhid', 100);
            $table->unsignedSmallInteger('age_years')->nullable();
            foreach (['facility_name', 'registration_type', 'gender', 'status', 'city', 'state', 'country',
                'postal_code', 'nationality', 'marital_status', 'payer_type', 'payer_name', 'payer_group',
                'payer_sub_group', 'lead_source', 'lead_source_name', 'referral_type', 'registered_by',
                'department', 'sub_department', 'registration_location', 'patient_type', 'registration_fee',
                'vip', 'dnd'] as $column) {
                $table->string($column, 255)->nullable();
            }
            foreach (['has_mobile', 'has_email', 'has_whatsapp', 'abha_linked'] as $column) {
                $table->boolean($column)->default(false);
            }
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'branch', 'registration_date']);
            $table->index(['tenant_id', 'branch', 'uhid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_registrations');
    }
};
