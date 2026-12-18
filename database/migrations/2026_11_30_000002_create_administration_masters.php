<?php

use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $t) {
            $t->unique(['tenant_id', 'code']);
            $t->text('description')->nullable();
        });
        Schema::table('roles', fn (Blueprint $t) => $t->unique('name'));
        Schema::table('branches', function (Blueprint $t) {
            foreach (['address', 'city', 'state', 'contact_number', 'email'] as $field) {
                $t->string($field)->nullable();
            }
        });
        Schema::create('sub_departments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained();
            $t->foreignId('department_id')->constrained()->restrictOnDelete();
            $t->string('code', 50);
            $t->string('name');
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['tenant_id', 'code']);
            $t->index(['tenant_id', 'is_active']);
        });
        Schema::table('permissions', fn (Blueprint $t) => $t->boolean('is_active')->default(true));
        foreach (['branches', 'departments', 'sub_departments', 'roles', 'permissions'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                if ($table !== 'roles') {
                    $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                }
                $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }

        // Updatable MySQL views expose the existing grants under Spatie's names.
        Schema::table('user_roles', fn (Blueprint $t) => $t->string('model_type')->default(User::class));
        DB::statement('CREATE OR REPLACE VIEW model_has_roles AS SELECT role_id, user_id AS model_id, model_type FROM user_roles');
        DB::statement('CREATE OR REPLACE VIEW role_has_permissions AS SELECT role_id, permission_id FROM role_permissions');
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $t->morphs('model');
            $t->primary(['permission_id', 'model_id', 'model_type'], 'model_permission_primary');
        });

        $group = DB::table('permission_groups')->where('slug', 'administration')->value('id')
            ?? DB::table('permission_groups')->insertGetId(['slug' => 'administration', 'name' => 'Administration']);
        $admin = DB::table('roles')->whereNull('tenant_id')->where('is_system', true)->where('slug', 'system_administrator')->value('id');
        foreach (['master_branches', 'master_departments', 'master_sub_departments', 'master_roles', 'master_permissions'] as $module) {
            foreach (RbacSeeder::MASTER_ACTIONS as $action) {
                $id = DB::table('permissions')->insertGetId([
                    'module' => $module, 'action' => $action, 'slug' => "$module.$action",
                    'group_id' => $group, 'name' => ucfirst($action).' '.str_replace('_', ' ', $module),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($admin) {
                    DB::table('role_permissions')->insert(['role_id' => $admin, 'permission_id' => $id]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS model_has_roles, role_has_permissions');
        Schema::table('user_roles', fn (Blueprint $t) => $t->dropColumn('model_type'));
        Schema::dropIfExists('model_has_permissions');
        DB::table('permissions')->whereNull('created_by')->whereIn('module', ['master_branches', 'master_departments', 'master_sub_departments', 'master_roles', 'master_permissions'])->whereIn('action', RbacSeeder::MASTER_ACTIONS)->delete();
        Schema::dropIfExists('sub_departments');
        foreach (['branches', 'departments', 'roles', 'permissions'] as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropConstrainedForeignId('updated_by');
                if ($table !== 'roles') {
                    $t->dropConstrainedForeignId('created_by');
                }
            });
        }
        Schema::table('roles', fn (Blueprint $t) => $t->dropUnique(['name']));
        Schema::table('permissions', fn (Blueprint $t) => $t->dropColumn('is_active'));
        Schema::table('departments', function (Blueprint $t) {
            $t->dropUnique(['tenant_id', 'code']);
            $t->dropColumn('description');
        });
        Schema::table('branches', fn (Blueprint $t) => $t->dropColumn(['address', 'city', 'state', 'contact_number', 'email']));
    }
};
