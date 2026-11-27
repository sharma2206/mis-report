<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'branch_id', 'code']);
            $table->index(['tenant_id', 'is_active']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_email_unique');
            $table->dropUnique('users_employee_id_unique');
            $table->unique(['tenant_id', 'email'], 'users_tenant_email_unique');
            $table->unique(['tenant_id', 'employee_id'], 'users_tenant_employee_unique');
            $table->unique(['tenant_id', 'employee_code'], 'users_tenant_employee_code_unique');
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->string('guard_name', 50)->default('web')->after('slug');
        });

        Schema::table('user_branches', function (Blueprint $table) {
            $table->foreignId('tenant_id')->after('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->after('tenant_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamp('expires_at')->nullable();
            $table->unique(['user_id', 'branch_id'], 'user_branches_user_branch_unique');
            $table->index(['tenant_id', 'branch_id']);
        });

        Schema::table('user_departments', function (Blueprint $table) {
            $table->foreignId('tenant_id')->after('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->after('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamp('expires_at')->nullable();
            $table->unique(['user_id', 'department_id'], 'user_departments_user_department_unique');
            $table->index(['tenant_id', 'department_id']);
        });

        Schema::table('role_branches', function (Blueprint $table) {
            $table->foreignId('tenant_id')->after('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->after('tenant_id')->constrained('branches')->cascadeOnDelete();
            $table->unique(['role_id', 'branch_id'], 'role_branches_role_branch_unique');
            $table->index(['tenant_id', 'branch_id']);
        });

        Schema::table('login_logs', function (Blueprint $table) {
            $table->foreignId('tenant_id')->after('id')->constrained()->cascadeOnDelete();
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::table('rbac_audit_logs', function (Blueprint $table) {
            $table->foreignId('tenant_id')->after('id')->constrained()->cascadeOnDelete();
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('rbac_audit_logs', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropIndex(['tenant_id', 'created_at']);
            $table->dropColumn('tenant_id');
        });
        Schema::table('login_logs', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropIndex(['tenant_id', 'created_at']);
            $table->dropColumn('tenant_id');
        });
        Schema::table('role_branches', function (Blueprint $table) {
            $table->dropUnique('role_branches_role_branch_unique');
            $table->dropForeign(['branch_id']);
            $table->dropForeign(['tenant_id']);
            $table->dropIndex(['tenant_id', 'branch_id']);
            $table->dropColumn(['branch_id', 'tenant_id']);
        });
        Schema::table('user_departments', function (Blueprint $table) {
            $table->dropUnique('user_departments_user_department_unique');
            $table->dropForeign(['assigned_by']);
            $table->dropForeign(['department_id']);
            $table->dropForeign(['tenant_id']);
            $table->dropIndex(['tenant_id', 'department_id']);
            $table->dropColumn(['assigned_by', 'department_id', 'tenant_id', 'assigned_at', 'expires_at']);
        });
        Schema::table('user_branches', function (Blueprint $table) {
            $table->dropUnique('user_branches_user_branch_unique');
            $table->dropForeign(['assigned_by']);
            $table->dropForeign(['branch_id']);
            $table->dropForeign(['tenant_id']);
            $table->dropIndex(['tenant_id', 'branch_id']);
            $table->dropColumn(['assigned_by', 'branch_id', 'tenant_id', 'assigned_at', 'expires_at']);
        });
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn('guard_name'));
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_tenant_email_unique');
            $table->dropUnique('users_tenant_employee_unique');
            $table->dropUnique('users_tenant_employee_code_unique');
            $table->unique('email');
            $table->unique('employee_id');
        });
        Schema::dropIfExists('departments');
    }
};
