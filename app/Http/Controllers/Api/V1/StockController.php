<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\ListRequest;
use App\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdjustStockRequest;
use App\Http\Resources\StockMovementResource;
use App\Models\Product;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;

class StockController extends Controller
{
    public function __construct(
        private readonly StockService $service,
    ) {}

    public function index(ListRequest $request): JsonResponse
    {
        return ApiResponse::paginated($this->service->history(
            $request->filters('product_id', 'user_id', 'type', 'date_from', 'date_to', 'category_id', 'category_key'),
            $this->perPage($request),
        ), StockMovementResource::class);
    }

    public function store(AdjustStockRequest $request, Product $product): JsonResponse
    {
        $movement = $this->service->apply($request->toDto())->load(['product', 'user']);

        return ApiResponse::success(StockMovementResource::make($movement), ApiResponse::MSG_CREATED, 201);
    }
}