<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->string('name', 255);
            $table->string('slug', 255);
            $table->string('timezone', 255)->default('Asia/Kolkata');
            $table->string('currency', 8)->default('INR');
            $table->string('date_format', 20)->default('d-m-Y');
            $table->boolean('is_active')->default('1');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique('slug', 'tenants_slug_unique');
        });

        Schema::create('hospitals', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->bigInteger('tenant_id')->unsigned();
            $table->string('name', 255);
            $table->string('slug', 255);
            $table->string('timezone', 255)->nullable();
            $table->string('currency', 8)->nullable();
            $table->boolean('is_active')->default('1');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique(['tenant_id', 'slug'], 'hospitals_tenant_id_slug_unique');
            $table->foreign('tenant_id', 'hospitals_tenant_id_foreign')->references('id')->on('tenants')->cascadeOnDelete();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->bigInteger('tenant_id')->unsigned();
            $table->bigInteger('hospital_id')->unsigned();
            $table->string('key', 50);
            $table->string('name', 255);
            $table->integer('bed_count')->unsigned()->default('0');
            $table->boolean('is_active')->default('1');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique(['tenant_id', 'key'], 'branches_tenant_id_key_unique');
            $table->index('hospital_id', 'branches_hospital_id_foreign');
            $table->foreign('hospital_id', 'branches_hospital_id_foreign')->references('id')->on('hospitals')->cascadeOnDelete();
            $table->foreign('tenant_id', 'branches_tenant_id_foreign')->references('id')->on('tenants')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
        Schema::dropIfExists('hospitals');
        Schema::dropIfExists('tenants');
    }
};
