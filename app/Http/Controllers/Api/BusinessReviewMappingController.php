<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BusinessReviewRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class BusinessReviewMappingController extends Controller
{
    private const TYPES = [
        'entity' => ['brm_entity_mappings', 'source_entity', 'reporting_entity', 80],
        'speciality' => ['brm_speciality_mappings', 'source_speciality', 'reporting_speciality', 100],
    ];

    public function index(BusinessReviewRequest $request, string $kind)
    {
        $scope = $request->scope();
        [$table,$source,$label] = self::TYPES[$kind];

        return DB::table($table)->where('tenant_id', $scope['tenant'])->whereIn('branch_id', array_keys($scope['branches']))
            ->select('branch_id', "$source as source", "$label as label", 'effective_from', 'effective_to', 'approved_by')
            ->orderByDesc('effective_from')->orderBy('id')->paginate($request->perPage());
    }

    public function store(BusinessReviewRequest $request, string $kind)
    {
        $scope = $request->scope();
        abort_if($scope['dept_restricted'], 403, 'Branch-wide configuration access is required.');
        [$table,$source,$label,$limit] = self::TYPES[$kind];
        $data = $request->validate(['branch_id' => 'required|integer', 'source' => "required|string|max:$limit", 'label' => "required|string|max:$limit",
            'effective_from' => 'required|date_format:Y-m-d', 'effective_to' => 'nullable|date_format:Y-m-d|after_or_equal:effective_from']);
        abort_unless(isset($scope['branches'][$data['branch_id']]), 403);

        return DB::transaction(function () use ($data, $scope, $table, $source, $label, $request) {
            DB::table('branches')->where('id', $data['branch_id'])->lockForUpdate()->firstOrFail();
            $key = ['tenant_id' => $scope['tenant'], 'branch_id' => $data['branch_id'], $source => $data['source']];
            $existing = DB::table($table)->where($key)->where('effective_from', '<=', $data['effective_to'] ?? '9999-12-31')
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $data['effective_from']))->get();
            // A successor may close one earlier open interval, preserving its history.
            if ($existing->count() === 1 && $existing[0]->effective_to === null && $existing[0]->effective_from < $data['effective_from']) {
                DB::table($table)->where('id', $existing[0]->id)->update(['effective_to' => CarbonImmutable::parse($data['effective_from'])->subDay()->toDateString(), 'updated_at' => now()]);
            } else {
                abort_if($existing->isNotEmpty(), 422, 'This mapping overlaps an existing interval.');
            }
            $id = DB::table($table)->insertGetId($key + [$label => $data['label'], 'effective_from' => $data['effective_from'], 'effective_to' => $data['effective_to'] ?? null,
                'approved_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);

            return response()->json(['id' => $id],201);
        });
    }
}
