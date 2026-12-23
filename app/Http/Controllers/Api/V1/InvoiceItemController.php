<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\AddInvoiceItemRequest;
use App\Http\Requests\CancelInvoiceRequest;
use App\Http\Requests\UpdateInvoiceItemRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\InvoiceService;
use Illuminate\Http\JsonResponse;

class InvoiceItemController extends Controller
{
    public function __construct(
        private readonly InvoiceService $service,
    ) {}

    public function store(AddInvoiceItemRequest $request, Invoice $invoice): JsonResponse
    {
        return ApiResponse::success(InvoiceResource::make($this->service->addItem($invoice, $request->toDto())), ApiResponse::MSG_CREATED, 201);
    }

    public function update(UpdateInvoiceItemRequest $request, Invoice $invoice, InvoiceItem $item): JsonResponse
    {
        return ApiResponse::success(InvoiceResource::make($this->service->updateItem($invoice, $item, $request->toDto())), ApiResponse::MSG_UPDATED);
    }

    public function destroy(CancelInvoiceRequest $request, Invoice $invoice, InvoiceItem $item): JsonResponse
    {
        return ApiResponse::success(InvoiceResource::make($this->service->removeItem($invoice, $item, $request->user()->id, $request->validated('reason'))), 'تم الحذف بنجاح.');
    }
}