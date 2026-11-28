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
        foreach (['manage_targets', 'approve_targets', 'manage_actions', 'verify'] as $action) {
            Permission::firstOrCreate(['slug' => 'brm_report.'.$action], ['module' => 'brm_report', 'action' => $action,
                'name' => 'Business Review — '.str_replace('_', ' ', $action), 'group_id' => $group->id]);
        }
    }
}
