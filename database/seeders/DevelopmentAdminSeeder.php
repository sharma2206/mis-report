<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DevelopmentAdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('INITIAL_ADMIN_EMAIL');
        $password = env('INITIAL_ADMIN_PASSWORD');

        if (! is_string($email) || $email === '' || ! is_string($password) || $password === '') {
            $this->command?->warn('Development administrator not created; INITIAL_ADMIN_EMAIL and INITIAL_ADMIN_PASSWORD are not both set.');

            return;
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 14) {
            throw new RuntimeException('Initial administrator credentials are invalid; use a valid email and a password of at least 14 characters.');
        }

        $tenant = Tenant::query()->where('slug', env('DEVELOPMENT_TENANT_SLUG', 'default'))->firstOrFail();
        $admin = User::updateOrCreate(
            ['tenant_id' => $tenant->id, 'email' => $email],
            [
                'name' => env('INITIAL_ADMIN_NAME', 'Development Administrator'),
                'password' => Hash::make($password),
                'role' => 'rbac',
                'branch' => null,
                'is_active' => true,
                'password_changed_at' => now(),
            ],
        );

        $role = Role::query()->where('slug', 'system_administrator')->firstOrFail();
        $admin->roles()->syncWithoutDetaching([$role->id => ['assigned_at' => now()]]);
        $admin->clearPermissionCache();
    }
}
