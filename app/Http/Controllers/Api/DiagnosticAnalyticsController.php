<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Services\DiagnosticAnalyticsService;
use Illuminate\Http\JsonResponse;
use Carbon\CarbonImmutable;

class DiagnosticAnalyticsController extends Controller
{
    public function index(AnalyticsRequest $request, DiagnosticAnalyticsService $service, string $type): JsonResponse
    {
        $allowed = $request->attributes->get('allowed_branches', []);
        $selected = $request->branches();
        $branches = $selected === 'all' ? $allowed : array_values(array_intersect($allowed, $selected));
        $to = $request->validated('to') ?? now()->toDateString();
        $from = $request->validated('from') ?? CarbonImmutable::parse($to)->startOfMonth()->toDateString();

        return response()->json(['success' => true, 'data' => $service->overview(
            $type, $branches,
            $from,
            $to,
            $request->filters(),
        )]);
    }
}
