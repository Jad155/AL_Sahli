<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePurchaseInvoiceRequest;
use App\Http\Resources\PurchaseInvoiceResource;
use App\Models\PurchaseInvoice;
use App\Services\PurchaseInvoiceService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** فواتير الشراء (إدخال بضاعة للمستودع): السوبر أدمن والأدمن. الإلغاء للسوبر أدمن بس. */
class PurchaseInvoiceController extends Controller
{
    public function __construct(
        private readonly PurchaseInvoiceService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::paginated($this->service->list(
            $request->only(['search', 'supplier', 'status', 'product_id', 'user_id', 'date_from', 'date_to']),
            $this->perPage($request),
        ), PurchaseInvoiceResource::class);
    }

    public function show(PurchaseInvoice $purchase): JsonResponse
    {
        return ApiResponse::success(PurchaseInvoiceResource::make($this->service->show($purchase)), ApiResponse::MSG_FETCHED);
    }

    public function store(StorePurchaseInvoiceRequest $request): JsonResponse
    {
        return ApiResponse::success(
            PurchaseInvoiceResource::make($this->service->create($request->toDto())),
            'تم إدخال فاتورة الشراء وزاد المخزون.',
            201,
        );
    }

    public function cancel(Request $request, PurchaseInvoice $purchase): JsonResponse
    {
        return ApiResponse::success(
            PurchaseInvoiceResource::make($this->service->cancel($purchase, $request->user()->id)),
            'تم إلغاء فاتورة الشراء ونقص المخزون.',
        );
    }
}
