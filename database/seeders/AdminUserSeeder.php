<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('INITIAL_ADMIN_EMAIL', 'admin@example.com');
        $password = env('INITIAL_ADMIN_PASSWORD', 'ChangeMeNow!2024');

        if (! is_string($email) || $email === '' || ! is_string($password) || $password === '') {
            $this->command?->warn('Administrator not created; explicit initial credentials were not supplied.');

            return;
        }

        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('INITIAL_ADMIN_EMAIL must contain a valid email address before seeding.');
        }

        if (! is_string($password) || strlen($password) < 14) {
            throw new RuntimeException('INITIAL_ADMIN_PASSWORD must be at least 14 characters before seeding.');
        }

        $admin = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => env('INITIAL_ADMIN_NAME', 'System Administrator'),
                'password' => Hash::make($password),
                'role' => 'rbac',
                'branch' => null,
                'is_active' => true,
                'password_changed_at' => now(),
            ],
        );

        $role = Role::query()->where('slug', 'system_administrator')->first();
        if ($role) {
            $admin->roles()->syncWithoutDetaching([$role->id]);
        }
    }
}
