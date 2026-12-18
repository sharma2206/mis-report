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
        Schema::table('hospitals', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
        });

        $group = DB::table('permission_groups')->where('slug', 'administration')->value('id');
        $admin = DB::table('roles')->whereNull('tenant_id')->where('slug', 'system_administrator')->value('id');
        foreach (RbacSeeder::MASTER_ACTIONS as $action) {
            $id = DB::table('permissions')->insertGetId([
                'group_id' => $group,
                'module' => 'master_hospitals',
                'action' => $action,
                'slug' => 'master_hospitals.'.$action,
                'name' => ucfirst($action).' hospitals',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($admin) {
                DB::table('role_permissions')->insert(['role_id' => $admin, 'permission_id' => $id]);
            }
        }
        if ($admin) {
            User::whereHas('roles', fn ($query) => $query->where('roles.id', $admin))
                ->eachById(fn (User $user) => $user->clearPermissionCache());
        }
    }

    public function down(): void
    {
        DB::table('permissions')->where('module', 'master_hospitals')->whereNull('created_by')->delete();
        Schema::table('hospitals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('updated_by');
        });
    }
};
