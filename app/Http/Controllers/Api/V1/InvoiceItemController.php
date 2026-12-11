<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AddInvoiceItemRequest;
use App\Http\Requests\UpdateInvoiceItemRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InvoiceItemController extends Controller
{
    public function __construct(
        private readonly InvoiceService $service,
    ) {}

    public function store(AddInvoiceItemRequest $request, Invoice $invoice): JsonResponse
    {
        return InvoiceResource::make($this->service->addItem($invoice, $request->toDto()))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateInvoiceItemRequest $request, Invoice $invoice, InvoiceItem $item): InvoiceResource
    {
        return InvoiceResource::make($this->service->updateItem($invoice, $item, $request->toDto()));
    }

    public function destroy(Request $request, Invoice $invoice, InvoiceItem $item): InvoiceResource
    {
        return InvoiceResource::make($this->service->removeItem($invoice, $item, $request->user()->id));
    }
}