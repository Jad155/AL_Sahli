<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\ListRequest;
use App\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\CancelInvoiceRequest;
use App\Http\Requests\FinalizeInvoiceRequest;
use App\Http\Requests\StartInvoiceRequest;
use App\Http\Requests\StoreInvoiceRequest;
use App\Http\Requests\UpdateInvoiceDetailsRequest;
use App\Http\Requests\UpdateInvoicePricesRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Services\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function __construct(
        private readonly InvoiceService $service,
    ) {}

    public function index(ListRequest $request): JsonResponse
    {
        // customer_name = البحث باسم الزبون، search = رقم الفاتورة أو اسم الزبون
        // الوركر بترجعلو فواتيره بس
        return ApiResponse::paginated($this->service->list(
            $request->filters(
                'customer_id', 'customer_name', 'search', 'invoice_number', 'seller_id',
                'status', 'payment_status', 'overdue', 'date_from', 'date_to', 'category_id', 'category_key',
            ),
            $this->perPage($request),
            $request->user(),
        ), InvoiceResource::class);
    }

    public function show(Invoice $invoice): JsonResponse
    {
        return ApiResponse::success(InvoiceResource::make($this->service->show($invoice)), ApiResponse::MSG_FETCHED);
    }

    /** البحث عن فاتورة برقمها الكامل (مثلاً INV-202612-00001) */
    public function byNumber(Request $request, string $number): JsonResponse
    {
        return ApiResponse::success(InvoiceResource::make($this->service->findByNumber($number, $request->user())), ApiResponse::MSG_FETCHED);
    }

    /** فاتورة كاملة بطلب واحد */
    public function store(StoreInvoiceRequest $request): JsonResponse
    {
        return ApiResponse::success(InvoiceResource::make($this->service->create($request->toDto())), ApiResponse::MSG_CREATED, 201);
    }

    /** بدء سلة بيع (مسودة) */
    public function draft(StartInvoiceRequest $request): JsonResponse
    {
        return ApiResponse::success(InvoiceResource::make($this->service->startDraft($request->toDto())), ApiResponse::MSG_CREATED, 201);
    }

    public function update(UpdateInvoiceDetailsRequest $request, Invoice $invoice): JsonResponse
    {
        return ApiResponse::success(InvoiceResource::make($this->service->updateDetails($invoice, $request->toDto())), ApiResponse::MSG_UPDATED);
    }

    public function updatePrices(UpdateInvoicePricesRequest $request, Invoice $invoice): JsonResponse
    {
        return ApiResponse::success(
            InvoiceResource::make($this->service->adjustPrices($invoice, $request->toDto(), $request->user())),
            ApiResponse::MSG_UPDATED,
        );
    }

    public function finalize(FinalizeInvoiceRequest $request, Invoice $invoice): JsonResponse
    {
        return ApiResponse::success(
            InvoiceResource::make($this->service->finalize($invoice, $request->toPaymentPlan(), $request->user()->id)),
            ApiResponse::MSG_DONE,
        );
    }

    public function cancel(CancelInvoiceRequest $request, Invoice $invoice): JsonResponse
    {
        return ApiResponse::success(InvoiceResource::make($this->service->cancel($invoice, $request->user(), $request->validated('reason'))), ApiResponse::MSG_DONE);
    }
}