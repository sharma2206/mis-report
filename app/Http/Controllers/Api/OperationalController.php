<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\OperationalRequest;
use App\Services\OperationalService;
use Illuminate\Http\JsonResponse;

class OperationalController extends Controller
{
    public function __construct(private OperationalService $service) {}

    public function kpis(OperationalRequest $request): JsonResponse
    {
        return $this->respond($this->forRequest($request)->getKpis($request->branch(), $request->reportDate()));
    }

    public function bedOccupancy(OperationalRequest $request): JsonResponse
    {
        return $this->respond($this->forRequest($request)->getBedOccupancy($request->branch(), $request->reportDate()));
    }

    public function admissions(OperationalRequest $request): JsonResponse
    {
        return $this->respond($this->forRequest($request)->getAdmissionStats($request->branch(), $request->from(), $request->to()));
    }

    public function census(OperationalRequest $request): JsonResponse
    {
        return $this->respond($this->forRequest($request)->getCensus($request->branch(), $request->reportDate()));
    }

    public function surgery(OperationalRequest $request): JsonResponse
    {
        return $this->respond($this->forRequest($request)->getSurgeryStats($request->branch(), $request->to(), $request->from()));
    }

    public function departments(OperationalRequest $request): JsonResponse
    {
        return $this->respond($this->forRequest($request)->getDepartmentOps($request->branch(), $request->from(), $request->to()));
    }

    public function doctors(OperationalRequest $request): JsonResponse
    {
        return $this->respond($this->forRequest($request)->getDoctorOps($request->branch(), $request->from(), $request->to()));
    }

    public function alerts(OperationalRequest $request): JsonResponse
    {
        return $this->respond($this->forRequest($request)->getAlerts($request->branch(), $request->reportDate()));
    }

    public function analytics(OperationalRequest $request): JsonResponse
    {
        return $this->respond($this->forRequest($request)->getAnalyticsTrends($request->branch(), $request->from(), $request->to()));
    }

    private function forRequest(OperationalRequest $request): OperationalService
    {
        return $this->service->forDepartments($request->departments());
    }

    private function respond(array $data): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data]);
    }
}
