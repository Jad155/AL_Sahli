<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreExchangeRateRequest;
use App\Http\Resources\ExchangeRateResource;
use App\Services\ExchangeRateService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class ExchangeRateController extends Controller
{
    public function __construct(
        private readonly ExchangeRateService $service,
    ) {}

    public function current(): JsonResponse
    {
        return ApiResponse::success(['usd_to_syp' => $this->service->currentRate(), 'currency' => 'SYP'], ApiResponse::MSG_FETCHED);
    }

    public function index(): JsonResponse
    {
        return ApiResponse::paginated($this->service->history(), ExchangeRateResource::class);
    }

    public function store(StoreExchangeRateRequest $request): JsonResponse
    {
        $rate = $this->service->update($request->toDto());
        $drafts = (int) $rate->synced_drafts;

        return ApiResponse::success(
            ExchangeRateResource::make($rate->load('setBy')),
            "تم تحديث سعر الصرف. أصبحت أسعار المنتجات وفق السعر الجديد، وعدد المسودات المحدّثة: {$drafts}. الفواتير النهائية تحتفظ بسعرها.",
            201,
        );
    }
}
