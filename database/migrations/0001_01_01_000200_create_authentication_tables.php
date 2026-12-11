<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->string('employee_id', 50)->nullable();
            $table->string('employee_code', 50)->nullable();
            $table->string('name', 255);
            $table->string('email', 255);
            $table->string('mobile', 20)->nullable();
            $table->string('role', 50)->default('viewer');
            $table->string('branch', 100)->nullable();
            $table->bigInteger('reporting_manager_id')->unsigned()->nullable();
            $table->date('date_of_joining')->nullable();
            $table->enum('employment_status', ['active', 'on_leave', 'resigned', 'terminated', 'probation'])->default('active');
            $table->date('date_of_exit')->nullable();
            $table->text('exit_reason')->nullable();
            $table->boolean('is_active')->default('1');
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password', 255);
            $table->tinyInteger('failed_login_attempts')->unsigned()->default('0');
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('last_logout_at')->nullable();
            $table->timestamp('password_changed_at')->nullable();
            $table->timestamp('password_expires_at')->nullable();
            $table->boolean('mfa_enabled')->default('0');
            $table->string('mfa_secret', 255)->nullable();
            $table->string('avatar', 500)->nullable();
            $table->string('timezone', 50)->default('Asia/Kolkata');
            $table->string('locale', 10)->default('en');
            $table->string('theme', 20)->default('light');
            $table->timestamp('last_activity_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->string('last_logout_ip', 45)->nullable();
            $table->string('remember_token', 100)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->bigInteger('tenant_id')->unsigned()->default('1');
            $table->unique('email', 'users_email_unique');
            $table->unique('employee_id', 'users_employee_id_unique');
            $table->index('reporting_manager_id', 'users_reporting_manager_id_foreign');
            $table->index('employment_status', 'users_employment_status_index');
            $table->index('locked_at', 'users_locked_at_index');
            $table->index('last_activity_at', 'users_last_activity_at_index');
            $table->index('role', 'users_role_index');
            $table->index('branch', 'users_branch_index');
            $table->index('tenant_id', 'users_tenant_id_index');
            $table->index('employee_code', 'users_employee_code_index');
            $table->foreign('reporting_manager_id', 'users_reporting_manager_id_foreign')->references('id')->on('users')->nullOnDelete();
            $table->foreign('tenant_id', 'users_tenant_id_foreign')->references('id')->on('tenants')->cascadeOnDelete();
        });

        Schema::create('user_profiles', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigInteger('user_id')->unsigned();
            $table->string('display_name', 100)->nullable();
            $table->string('emergency_contact_name', 100)->nullable();
            $table->string('emergency_contact_phone', 20)->nullable();
            $table->text('bio')->nullable();
            $table->text('notes')->nullable();
            $table->string('timezone', 50)->default('Asia/Kolkata');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->primary('user_id');
            $table->foreign('user_id', 'user_profiles_user_id_foreign')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->string('email', 255);
            $table->string('token', 255);
            $table->timestamp('created_at')->nullable();
            $table->primary('email');
        });

        Schema::create('password_history', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->bigInteger('user_id')->unsigned();
            $table->string('password_hash', 255);
            $table->timestamp('created_at')->useCurrent();
            $table->index('user_id', 'password_history_user_id_index');
            $table->foreign('user_id', 'password_history_user_id_foreign')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->string('tokenable_type', 255);
            $table->bigInteger('tokenable_id')->unsigned();
            $table->text('name');
            $table->string('token', 64);
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique('token', 'personal_access_tokens_token_unique');
            $table->index(['tokenable_type', 'tokenable_id'], 'personal_access_tokens_tokenable_type_tokenable_id_index');
            $table->index('expires_at', 'personal_access_tokens_expires_at_index');
        });

        Schema::create('login_logs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->bigInteger('user_id')->unsigned();
            $table->enum('event', ['login', 'logout', 'failed_login', 'locked', 'unlocked', 'password_reset', 'force_logout']);
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('browser', 100)->nullable();
            $table->string('location', 200)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'event'], 'login_logs_user_id_event_index');
            $table->index('created_at', 'login_logs_created_at_index');
            $table->foreign('user_id', 'login_logs_user_id_foreign')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_logs');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('password_history');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('user_profiles');
        Schema::dropIfExists('users');
    }
};
