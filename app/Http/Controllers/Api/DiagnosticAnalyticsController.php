<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Services\DiagnosticAnalyticsService;
use Illuminate\Http\JsonResponse;

class DiagnosticAnalyticsController extends Controller
{
    public function index(AnalyticsRequest $request, DiagnosticAnalyticsService $service, string $type): JsonResponse
    {
        $allowed = $request->attributes->get('allowed_branches', []);
        $selected = $request->branches();
        $branches = $selected === 'all' ? $allowed : array_values(array_intersect($allowed, $selected));

        return response()->json(['success' => true, 'data' => $service->overview(
            $type, $branches,
            $request->validated('from') ?? now()->startOfMonth()->toDateString(),
            $request->validated('to') ?? now()->toDateString(),
            $request->filters(),
        )]);
    }
}
