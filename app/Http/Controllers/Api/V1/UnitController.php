<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveUnitRequest;
use App\Http\Resources\UnitResource;
use App\Models\Unit;
use App\Services\UnitService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class UnitController extends Controller
{
    public function __construct(
        private readonly UnitService $service,
    ) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success(UnitResource::collection($this->service->list()), ApiResponse::MSG_FETCHED);
    }

    public function store(SaveUnitRequest $request): JsonResponse
    {
        return ApiResponse::success(UnitResource::make($this->service->create($request->validated())), ApiResponse::MSG_CREATED, 201);
    }

    public function update(SaveUnitRequest $request, Unit $unit): JsonResponse
    {
        return ApiResponse::success(UnitResource::make($this->service->update($unit, $request->validated())), ApiResponse::MSG_UPDATED);
    }
}
