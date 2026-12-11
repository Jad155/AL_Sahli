<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdjustStockRequest;
use App\Http\Resources\StockMovementResource;
use App\Models\Product;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockController extends Controller
{
    public function __construct(
        private readonly StockService $service,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return StockMovementResource::collection($this->service->history(
            $request->integer('product_id') ?: null,
            $this->perPage($request),
        ));
    }

    public function store(AdjustStockRequest $request, Product $product): JsonResponse
    {
        $movement = $this->service->apply($request->toDto())->load(['product', 'user']);

        return StockMovementResource::make($movement)->response()->setStatusCode(201);
    }
}