<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use PDOException;

class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::connection()->selectOne('SELECT 1', [], false);
            $ready = true;
        } catch (PDOException) {
            $ready = false;
        }

        return response()->json([
            'status' => $ready ? 'ok' : 'degraded',
            'timestamp' => now()->toISOString(),
            'db' => $ready ? 'ok' : 'error',
        ], $ready ? 200 : 503, ['Cache-Control' => 'no-store']);
    }
}
