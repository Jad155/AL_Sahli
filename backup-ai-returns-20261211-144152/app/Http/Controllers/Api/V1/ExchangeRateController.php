<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExchangeRateRequest;
use App\Http\Resources\ExchangeRateResource;
use App\Services\ExchangeRateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ExchangeRateController extends Controller
{
    public function __construct(
        private readonly ExchangeRateService $service,
    ) {}

    public function current(): JsonResponse
    {
        return response()->json([
            'data' => ['usd_to_aed' => $this->service->currentRate()],
        ]);
    }

    public function index(): AnonymousResourceCollection
    {
        return ExchangeRateResource::collection($this->service->history());
    }

    public function store(StoreExchangeRateRequest $request): JsonResponse
    {
        $rate = $this->service->update($request->toDto())->load('setBy');

        return ExchangeRateResource::make($rate)
            ->response()
            ->setStatusCode(201);
    }
}