<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\PermissionGroup;
use Illuminate\Database\Seeder;

class BusinessReviewPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $group = PermissionGroup::firstOrCreate(['slug' => 'reports'], ['name' => 'Reports', 'icon' => 'file-bar-chart']);
        $permissions = [];
        foreach (RbacSeeder::BRM_ACTIONS as $action) {
            $slug = 'brm_report.'.$action;
            $permission = Permission::firstOrCreate(['slug' => $slug], ['module' => 'brm_report', 'action' => $action,
                'name' => 'Business Review — '.str_replace('_', ' ', $action), 'group_id' => $group->id]);
            $permissions[$slug] = $permission->id;
        }
        (new RbacSeeder)->grantDefaultBrmPermissions($permissions);
    }
}
