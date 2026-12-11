<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mis_reports', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->string('branch', 255);
            $table->date('report_date');
            $table->integer('occupancy')->default('0');
            $table->decimal('occupancy_pct', 5, 2)->default('0.00');
            $table->integer('admission')->default('0');
            $table->integer('discharge')->default('0');
            $table->integer('total_op')->default('0');
            $table->integer('er_count')->default('0');
            $table->integer('surgery_count')->default('0');
            $table->json('sources')->nullable();
            $table->json('report_data')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->bigInteger('tenant_id')->unsigned()->default('1');
            $table->unique(['tenant_id', 'branch', 'report_date'], 'mis_reports_tenant_id_branch_report_date_unique');
            $table->index(['branch', 'report_date', 'occupancy'], 'idx_mis_branch_date_occupancy');
            $table->index('branch', 'mis_reports_branch_index');
            $table->index('report_date', 'mis_reports_report_date_index');
            $table->index('tenant_id', 'mis_reports_tenant_id_index');
            $table->foreign('tenant_id', 'mis_reports_tenant_id_foreign')->references('id')->on('tenants')->cascadeOnDelete();
        });

        Schema::create('import_logs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->string('branch', 32);
            $table->string('report_type', 32)->nullable();
            $table->date('report_date');
            $table->string('uploaded_by', 255)->nullable();
            $table->bigInteger('user_id')->unsigned()->nullable();
            $table->json('files_uploaded')->nullable();
            $table->integer('rows_imported')->default('0');
            $table->integer('rows_skipped')->default('0');
            $table->integer('rows_errored')->default('0');
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->integer('duration_ms')->nullable();
            $table->string('status', 16)->default('success');
            $table->text('notes')->nullable();
            $table->timestamp('rolled_back_at')->nullable();
            $table->string('rolled_back_by', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->bigInteger('tenant_id')->unsigned()->default('1');
            $table->index('user_id', 'import_logs_user_id_foreign');
            $table->index('branch', 'import_logs_branch_index');
            $table->index('report_date', 'import_logs_report_date_index');
            $table->index(['branch', 'report_type', 'report_date'], 'idx_import_logs_lookup');
            $table->index('tenant_id', 'import_logs_tenant_id_index');
            $table->foreign('tenant_id', 'import_logs_tenant_id_foreign')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('user_id', 'import_logs_user_id_foreign')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('kpi_definitions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->bigInteger('tenant_id')->unsigned();
            $table->string('code', 64);
            $table->string('name', 255);
            $table->string('description', 255)->nullable();
            $table->string('source', 32);
            $table->string('calculator', 64);
            $table->string('format', 16)->default('number');
            $table->boolean('is_active')->default('1');
            $table->smallInteger('sort_order')->unsigned()->default('0');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique(['tenant_id', 'code'], 'kpi_definitions_tenant_id_code_unique');
            $table->index('tenant_id', 'kpi_definitions_tenant_id_index');
            $table->foreign('tenant_id', 'kpi_definitions_tenant_id_foreign')->references('id')->on('tenants')->cascadeOnDelete();
        });

        Schema::create('source_capabilities', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->bigInteger('tenant_id')->unsigned();
            $table->string('source_key', 80);
            $table->string('adapter', 120)->nullable();
            $table->string('status', 30)->default('not_connected');
            $table->timestamp('last_synced_at')->nullable();
            $table->json('capabilities')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique(['tenant_id', 'source_key'], 'source_capabilities_tenant_id_source_key_unique');
            $table->foreign('tenant_id', 'source_capabilities_tenant_id_foreign')->references('id')->on('tenants')->cascadeOnDelete();
        });

        Schema::create('data_quality_snapshots', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->bigInteger('tenant_id')->unsigned();
            $table->string('branch', 255)->nullable();
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->json('counts');
            $table->timestamp('scanned_at');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->index(['tenant_id', 'branch', 'scanned_at'], 'dq_tenant_branch_scanned');
            $table->foreign('tenant_id', 'data_quality_snapshots_tenant_id_foreign')->references('id')->on('tenants')->cascadeOnDelete();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->bigInteger('user_id')->unsigned()->nullable();
            $table->string('event', 255);
            $table->string('auditable_type', 255)->nullable();
            $table->bigInteger('auditable_id')->unsigned()->nullable();
            $table->string('branch', 255)->nullable();
            $table->string('report_date', 255)->nullable();
            $table->json('payload')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->bigInteger('tenant_id')->unsigned()->default('1');
            $table->index(['user_id', 'created_at'], 'audit_logs_user_id_created_at_index');
            $table->index(['event', 'branch', 'created_at'], 'audit_logs_event_branch_created_at_index');
            $table->index('user_agent', 'audit_logs_user_agent_index');
            $table->index('tenant_id', 'audit_logs_tenant_id_index');
            $table->foreign('tenant_id', 'audit_logs_tenant_id_foreign')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('user_id', 'audit_logs_user_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('data_quality_snapshots');
        Schema::dropIfExists('source_capabilities');
        Schema::dropIfExists('kpi_definitions');
        Schema::dropIfExists('import_logs');
        Schema::dropIfExists('mis_reports');
    }
};
