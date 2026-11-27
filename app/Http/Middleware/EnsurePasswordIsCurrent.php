<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordIsCurrent
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $days = (int) config('auth.password_expiry_days', 90);

        if ($user && $days > 0) {
            $changedAt = $user->password_changed_at;
            if ($changedAt === null || $changedAt->lte(now()->subDays($days))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Your password has expired. Reset it before continuing.',
                    'code' => 'PASSWORD_EXPIRED',
                ], 403);
            }
        }

        return $next($request);
    }
}
