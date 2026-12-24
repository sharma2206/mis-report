<?php

namespace App\Services;

use App\Models\HospitalBranch;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

final class ReportDeliveryAccess
{
    private static function activeUsers(): Builder
    {
        $tenantId = TenantContext::id() ?? throw new RuntimeException('Report requires a tenant.');

        return User::query()->where('tenant_id', $tenantId)
            ->where('is_active', true)->whereNull('locked_at');
    }

    public static function recipients(string $branch, string $permission, ?string $email = null): array
    {
        return self::activeUsers()->whereIn('role', ['admin', 'manager'])
            ->when($email !== null, fn ($query) => $query->where('email', $email))
            ->get()
            ->filter(function (User $user) use ($branch, $permission, $email) {
                if ($email !== null) {
                    $user->clearPermissionCache();
                }

                return $user->hasPermission($permission)
                    && $user->hasGlobalBranchAccess() && $user->canAccessBranch($branch);
            })
            ->pluck('email')->all();
    }

    public static function authorize(string $branch, string $email, string $permission, ?int $requesterId = null): void
    {
        if (! HospitalBranch::where('key', $branch)->where('is_active', true)->exists()) {
            throw new RuntimeException('Report branch is inactive or unavailable.');
        }

        if ($requesterId === null) {
            if (in_array($email, self::recipients($branch, $permission, $email), true)) {
                return;
            }
        } else {
            $user = self::activeUsers()->find($requesterId);
            $user?->clearPermissionCache();
            if ($user && $user->hasPermission($permission) && $user->canAccessBranch($branch)) {
                return;
            }
        }

        throw new RuntimeException('Report delivery authorization has expired.');
    }
}
