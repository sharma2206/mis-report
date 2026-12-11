<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permission_groups', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->string('name', 255);
            $table->string('slug', 255);
            $table->string('description', 255)->nullable();
            $table->string('icon', 255)->default('shield');
            $table->tinyInteger('sort_order')->unsigned()->default('0');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique('slug', 'permission_groups_slug_unique');
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->bigInteger('group_id')->unsigned();
            $table->string('module', 255);
            $table->string('action', 255);
            $table->string('slug', 255);
            $table->string('guard_name', 50)->default('web');
            $table->string('name', 255);
            $table->string('description', 255)->nullable();
            $table->tinyInteger('sort_order')->unsigned()->default('0');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->unique(['module', 'action'], 'permissions_module_action_unique');
            $table->unique('slug', 'permissions_slug_unique');
            $table->index('group_id', 'permissions_group_id_foreign');
            $table->index('module', 'permissions_module_index');
            $table->foreign('group_id', 'permissions_group_id_foreign')->references('id')->on('permission_groups')->cascadeOnDelete();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->bigInteger('tenant_id')->unsigned()->nullable();
            $table->string('name', 255);
            $table->string('slug', 255);
            $table->string('description', 255)->nullable();
            $table->enum('type', ['system', 'custom'])->default('custom');
            $table->boolean('is_system')->default('0');
            $table->boolean('is_active')->default('1');
            $table->string('color', 20)->default('#3b82f6');
            $table->string('icon', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->bigInteger('created_by')->unsigned()->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->unique('slug', 'roles_slug_unique');
            $table->index('created_by', 'roles_created_by_foreign');
            $table->index('tenant_id', 'roles_tenant_id_index');
            $table->foreign('created_by', 'roles_created_by_foreign')->references('id')->on('users')->nullOnDelete();
            $table->foreign('tenant_id', 'roles_tenant_id_foreign')->references('id')->on('tenants')->nullOnDelete();
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigInteger('role_id')->unsigned();
            $table->bigInteger('permission_id')->unsigned();
            $table->bigInteger('granted_by')->unsigned()->nullable();
            $table->timestamp('granted_at')->useCurrent();
            $table->primary(['role_id', 'permission_id']);
            $table->index('permission_id', 'role_permissions_permission_id_foreign');
            $table->index('granted_by', 'role_permissions_granted_by_foreign');
            $table->foreign('granted_by', 'role_permissions_granted_by_foreign')->references('id')->on('users')->nullOnDelete();
            $table->foreign('permission_id', 'role_permissions_permission_id_foreign')->references('id')->on('permissions')->cascadeOnDelete();
            $table->foreign('role_id', 'role_permissions_role_id_foreign')->references('id')->on('roles')->cascadeOnDelete();
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigInteger('user_id')->unsigned();
            $table->bigInteger('role_id')->unsigned();
            $table->bigInteger('assigned_by')->unsigned()->nullable();
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamp('expires_at')->nullable();
            $table->primary(['user_id', 'role_id']);
            $table->index('role_id', 'user_roles_role_id_foreign');
            $table->index('assigned_by', 'user_roles_assigned_by_foreign');
            $table->foreign('assigned_by', 'user_roles_assigned_by_foreign')->references('id')->on('users')->nullOnDelete();
            $table->foreign('role_id', 'user_roles_role_id_foreign')->references('id')->on('roles')->cascadeOnDelete();
            $table->foreign('user_id', 'user_roles_user_id_foreign')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('user_branches', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigInteger('user_id')->unsigned();
            $table->string('branch', 50);
            $table->primary(['user_id', 'branch']);
            $table->foreign('user_id', 'user_branches_user_id_foreign')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('user_departments', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigInteger('user_id')->unsigned();
            $table->string('department', 100);
            $table->primary(['user_id', 'department']);
            $table->foreign('user_id', 'user_departments_user_id_foreign')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('role_branches', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigInteger('role_id')->unsigned();
            $table->string('branch', 50);
            $table->primary(['role_id', 'branch']);
            $table->foreign('role_id', 'role_branches_role_id_foreign')->references('id')->on('roles')->cascadeOnDelete();
        });

        Schema::create('rbac_audit_logs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->bigIncrements('id');
            $table->bigInteger('actor_id')->unsigned()->nullable();
            $table->string('action', 100);
            $table->string('target_type', 100)->nullable();
            $table->bigInteger('target_id')->unsigned()->nullable();
            $table->string('target_name', 255)->nullable();
            $table->json('meta')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['target_type', 'target_id'], 'rbac_audit_logs_target_type_target_id_index');
            $table->index('actor_id', 'rbac_audit_logs_actor_id_index');
            $table->index('created_at', 'rbac_audit_logs_created_at_index');
            $table->foreign('actor_id', 'rbac_audit_logs_actor_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rbac_audit_logs');
        Schema::dropIfExists('role_branches');
        Schema::dropIfExists('user_departments');
        Schema::dropIfExists('user_branches');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('permission_groups');
    }
};
