<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_DEFAULT_EMAIL', 'admin@example.com');
        $password = env('ADMIN_DEFAULT_PASSWORD');

        if (! is_string($password) || $password === '') {
            $this->command?->warn('Administrator not created; ADMIN_DEFAULT_PASSWORD is not set.');

            return;
        }

        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('ADMIN_DEFAULT_EMAIL must contain a valid email address before seeding.');
        }

        if (! is_string($password)) {
            throw new RuntimeException('ADMIN_DEFAULT_PASSWORD must be a string before seeding.');
        }

        DB::transaction(function () use ($email, $password): void {
            $tenant = Tenant::query()
                ->where('slug', env('ADMIN_DEFAULT_TENANT_SLUG', env('DEVELOPMENT_TENANT_SLUG', 'default')))
                ->where('is_active', true)
                ->lockForUpdate()
                ->firstOrFail();
            $role = Role::query()
                ->whereNull('tenant_id')
                ->where('slug', 'system_administrator')
                ->where('is_system', true)
                ->where('is_active', true)
                ->firstOrFail();
            $matches = User::query()->where('email', $email)->lockForUpdate()->get();

            if ($matches->count() > 1 || ($matches->isNotEmpty() && (int) $matches->first()->tenant_id !== (int) $tenant->id)) {
                throw new RuntimeException('ADMIN_DEFAULT_EMAIL already belongs to another tenant. Choose a globally unique login email.');
            }

            $admin = $matches->first() ?? User::create([
                'tenant_id' => $tenant->id,
                'name' => env('ADMIN_DEFAULT_NAME', 'System Administrator'),
                'email' => $email,
                'password' => Hash::make($password),
                'role' => 'rbac',
                'branch' => null,
                'is_active' => true,
                'password_changed_at' => now(),
            ]);

            $admin->roles()->syncWithoutDetaching([$role->id => ['assigned_at' => now()]]);
            $admin->clearPermissionCache();
        });
    }
}
