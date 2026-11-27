<?php

namespace Database\Factories;

use App\Models\Permission;
use App\Models\PermissionGroup;
use App\Models\Role;
use App\Models\User;
use App\Support\LegacyRolePermissions;
use App\Support\TenantContext;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'tenant_id' => TenantContext::resolveId(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'password_changed_at' => now(),
            'remember_token' => Str::random(10),
            'role' => 'viewer',
            'branch' => null,
            'is_active' => true,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            $legacyRole = (string) $user->role;

            if ($legacyRole === 'admin') {
                (new RbacSeeder)->run();
                $role = Role::query()->where('slug', 'system_administrator')->firstOrFail();
                $user->roles()->syncWithoutDetaching([$role->id]);
                $user->clearPermissionCache();

                return;
            }

            $permissionSlugs = LegacyRolePermissions::for($legacyRole);
            if ($permissionSlugs === []) {
                return;
            }

            $group = PermissionGroup::firstOrCreate(
                ['slug' => 'factory_access'],
                ['name' => 'Factory Access', 'icon' => 'shield', 'sort_order' => 255],
            );
            $permissionIds = collect($permissionSlugs)->map(function (string $slug) use ($group): int {
                [$module, $action] = explode('.', $slug, 2);

                return Permission::firstOrCreate(
                    ['slug' => $slug],
                    [
                        'group_id' => $group->id,
                        'module' => $module,
                        'action' => $action,
                        'name' => str($slug)->replace(['.', '_'], ' ')->title(),
                    ],
                )->id;
            });
            $role = Role::firstOrCreate(
                ['slug' => "factory_{$legacyRole}"],
                ['name' => "Factory {$legacyRole}", 'type' => 'custom', 'is_active' => true],
            );
            $role->permissions()->syncWithoutDetaching($permissionIds);
            $user->roles()->syncWithoutDetaching([$role->id]);
            $user->clearPermissionCache();
        });
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    public function admin(): static
    {
        return $this->state(['role' => 'admin', 'branch' => null]);
    }

    public function manager(?string $branch = null): static
    {
        return $this->state(['role' => 'manager', 'branch' => $branch]);
    }
}
