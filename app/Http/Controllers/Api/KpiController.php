<?php

namespace App\Http\Controllers\Api;

use App\Models\KpiDefinition;
use App\Services\KpiEngine;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use App\Http\Requests\AnalyticsRequest;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

class KpiController extends Controller
{
    public function __construct(private KpiEngine $engine) {}

    public function index(): JsonResponse
    {
        $definitions = KpiDefinition::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['code', 'name', 'description', 'source', 'format', 'calculator', 'updated_at'])
            ->map(fn (KpiDefinition $definition) => $definition->toArray() + $this->engine->methodology($definition));

        return response()->json([
            'success' => true,
            'data'    => $definitions,
        ]);
    }

    public function show(AnalyticsRequest $request, string $code): JsonResponse
    {
        $data = $request->validate([
            'branch' => [
                'required',
                'string',
                Rule::exists('branches', 'key')->where(
                    fn ($query) => $query
                        ->where('is_active', true)
                        ->where('tenant_id', TenantContext::id())
                ),
            ],
            'from'   => 'required|date_format:Y-m-d',
            'to'     => 'nullable|date_format:Y-m-d|after_or_equal:from',
        ]);

        $definition = KpiDefinition::query()
            ->where('code', $code)
            ->where('is_active', true)
            ->firstOrFail();

        $value = $this->engine->evaluate(
            $definition,
            $data['branch'],
            $data['from'],
            $data['to'] ?? null,
            $request->filters(),
        );

        return response()->json([
            'success' => true,
            'data'    => [
                'code'   => $definition->code,
                'name'   => $definition->name,
                'format' => $definition->format,
                'source' => $definition->source,
                'value'  => $value,
                'from' => $data['from'],
                'to' => $data['to'] ?? $data['from'],
                'calculated_at' => now()->toISOString(),
            ] + $this->engine->methodology($definition),
        ]);
    }
}
