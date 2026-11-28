<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\HospitalBranchSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserSeederTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_is_seeded_idempotently_and_can_log_in_with_global_access(): void
    {
        $keys = [
            'ADMIN_DEFAULT_NAME' => 'System Administrator',
            'ADMIN_DEFAULT_EMAIL' => 'admin-seeder-test@example.com',
            'ADMIN_DEFAULT_PASSWORD' => 'OnlyForTests-Admin-1234!',
            'ADMIN_DEFAULT_TENANT_SLUG' => 'default',
            'DEVELOPMENT_TENANT_SLUG' => 'default',
        ];
        $previous = array_intersect_key($_SERVER, $keys);
        $_SERVER = array_replace($_SERVER, $keys);

        try {
            $this->seed(TenantSeeder::class);
            $this->seed(HospitalBranchSeeder::class);
            $this->seed(RbacSeeder::class);
            $this->seed(AdminUserSeeder::class);

            $admin = User::where('email', $keys['ADMIN_DEFAULT_EMAIL'])->firstOrFail();
            $this->assertTrue(Hash::check($keys['ADMIN_DEFAULT_PASSWORD'], $admin->password));
            $this->assertTrue($admin->is_active);
            $this->assertNull($admin->branch);
            $this->assertTrue($admin->hasPermission('system.admin'));
            $this->assertTrue($admin->hasGlobalBranchAccess());

            $admin->update(['password' => 'A-rotated-admin-password!']);
            $this->seed(AdminUserSeeder::class);
            $this->assertSame(1, User::where('email', $keys['ADMIN_DEFAULT_EMAIL'])->count());
            $this->assertTrue(Hash::check('A-rotated-admin-password!', $admin->fresh()->password));
            $this->assertSame(1, $admin->roles()->where('slug', 'system_administrator')->count());

            $this->postJson('/api/v1/auth/login', [
                'email' => $keys['ADMIN_DEFAULT_EMAIL'],
                'password' => 'wrong-password',
            ])->assertUnprocessable()->assertJsonValidationErrors('email');

            $this->postJson('/api/v1/auth/login', [
                'email' => $keys['ADMIN_DEFAULT_EMAIL'],
                'password' => 'A-rotated-admin-password!',
            ])->assertOk()->assertJsonPath('user.email', $keys['ADMIN_DEFAULT_EMAIL']);
        } finally {
            $_SERVER = array_replace(array_diff_key($_SERVER, $keys), $previous);
        }
    }
}
