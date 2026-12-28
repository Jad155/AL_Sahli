<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CancelInvoiceRequest;
use App\Http\Requests\StorePurchaseInvoiceRequest;
use App\Http\Resources\PurchaseInvoiceResource;
use App\Models\PurchaseInvoice;
use App\Services\PurchaseInvoiceService;
use App\Http\Requests\ListRequest;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/** فواتير الشراء (إدخال بضاعة للمستودع): السوبر أدمن والأدمن. الإلغاء للسوبر أدمن بس. */
class PurchaseInvoiceController extends Controller
{
    public function __construct(
        private readonly PurchaseInvoiceService $service,
    ) {}

    public function index(ListRequest $request): JsonResponse
    {
        return ApiResponse::paginated($this->service->list(
            $request->filters('search', 'supplier', 'status', 'product_id', 'user_id', 'date_from', 'date_to', 'category_id', 'category_key'),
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
            'تم إدخال فاتورة الشراء وزيادة المخزون.',
            201,
        );
    }

    public function cancel(CancelInvoiceRequest $request, PurchaseInvoice $purchase): JsonResponse
    {
        return ApiResponse::success(
            PurchaseInvoiceResource::make($this->service->cancel($purchase, $request->user()->id, $request->validated('reason'))),
            'تم إلغاء فاتورة الشراء وإنقاص المخزون.',
        );
    }
}
