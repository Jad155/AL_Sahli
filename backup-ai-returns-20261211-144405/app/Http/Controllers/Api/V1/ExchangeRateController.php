<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExchangeRateRequest;
use App\Http\Resources\ExchangeRateResource;
use App\Services\ExchangeRateService;
use App\Support\ApiResponse;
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
            'data' => ['usd_to_syp' => $this->service->currentRate(), 'currency' => 'SYP'],
        ]);
    }

    public function index(): AnonymousResourceCollection
    {
        return ExchangeRateResource::collection($this->service->history());
    }

    public function store(StoreExchangeRateRequest $request): JsonResponse
    {
        $rate = $this->service->update($request->toDto());
        $drafts = (int) $rate->synced_drafts;

        return ApiResponse::created(
            ExchangeRateResource::make($rate->load('setBy')),
            "تم تحديث سعر الصرف. كل أسعار المنتجات صارت بالسعر الجديد، وتحدّثت {$drafts} فاتورة مسودة. الفواتير النهائية بتحتفظ بسعرها."
        );
    }
}
