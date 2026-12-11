<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\BusinessReviewPermissionSeeder;
use Database\Seeders\BusinessReviewUserSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BusinessReviewUserSeederTest extends TestCase
{
    use DatabaseTransactions;

    public function test_defaults_have_distinct_permissions_and_reseeding_preserves_credentials(): void
    {
        $keys = ['DEVELOPMENT_TENANT_SLUG'=>'default','BRM_DEFAULT_BRANCH'=>'oragadam','BRM_DEFAULT_DEPARTMENT'=>''];
        foreach (['finance','operations','viewer'] as $account) {
            $prefix = 'BRM_'.strtoupper($account);
            $keys[$prefix.'_EMAIL'] = $account.'@seeder-test.invalid';
            $keys[$prefix.'_PASSWORD'] = 'OnlyForTests-'.$account.'-1234';
        }
        $previous = array_intersect_key($_SERVER, $keys);
        $_SERVER = array_replace($_SERVER,$keys);
        try {
            $this->seed(RbacSeeder::class);
            $this->seed(BusinessReviewUserSeeder::class);
            $ops = User::where('email',$keys['BRM_OPERATIONS_EMAIL'])->firstOrFail();
            $finance = User::where('email',$keys['BRM_FINANCE_EMAIL'])->firstOrFail();
            $viewer = User::where('email',$keys['BRM_VIEWER_EMAIL'])->firstOrFail();
            $this->assertSame(['oragadam'],$ops->branch_list);
            $this->assertTrue($finance->hasPermission('brm_report.approve_targets'));
            $this->assertTrue($viewer->hasPermission('brm_report.view'));
            $this->assertFalse($viewer->hasPermission('brm_report.export'));
            $this->assertFalse($ops->hasPermission('brm_report.approve_targets'));
            $grant = Permission::where('slug','brm_report.manage_actions')->firstOrFail();
            $ops->roles()->firstOrFail()->permissions()->detach($grant->id);
            $ops->clearPermissionCache();
            $this->assertFalse($ops->hasPermission($grant->slug));
            $this->seed(BusinessReviewPermissionSeeder::class);
            $this->assertTrue($ops->hasPermission($grant->slug));
            $ops->update(['password'=>'A-rotated-test-password','is_active'=>false]);
            $this->seed(BusinessReviewUserSeeder::class);
            $this->assertTrue(Hash::check('A-rotated-test-password',$ops->fresh()->password));
            $this->assertFalse($ops->fresh()->is_active);
            $this->assertSame(1,$ops->roles()->count());
        } finally {
            $_SERVER = array_replace(array_diff_key($_SERVER,$keys),$previous);
        }
    }
}
