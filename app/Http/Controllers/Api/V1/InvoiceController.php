<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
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
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InvoiceController extends Controller
{
    public function __construct(
        private readonly InvoiceService $service,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        // customer_name = البحث باسم الزبون، search = رقم الفاتورة أو اسم الزبون
        // الوركر بترجعلو فواتيره بس
        return InvoiceResource::collection($this->service->list(
            $request->only([
                'customer_id', 'customer_name', 'search', 'invoice_number', 'seller_id',
                'status', 'payment_status', 'overdue', 'date_from', 'date_to',
            ]),
            $this->perPage($request),
            $request->user(),
        ));
    }

    public function show(Invoice $invoice): InvoiceResource
    {
        return InvoiceResource::make($this->service->show($invoice));
    }

    /** البحث عن فاتورة برقمها الكامل (مثلاً INV-202612-00001) */
    public function byNumber(Request $request, string $number): InvoiceResource
    {
        return InvoiceResource::make($this->service->findByNumber($number, $request->user()));
    }

    /** فاتورة كاملة بطلب واحد */
    public function store(StoreInvoiceRequest $request): JsonResponse
    {
        return InvoiceResource::make($this->service->create($request->toDto()))
            ->response()
            ->setStatusCode(201);
    }

    /** بدء سلة بيع (مسودة) */
    public function draft(StartInvoiceRequest $request): JsonResponse
    {
        return InvoiceResource::make($this->service->startDraft($request->toDto()))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateInvoiceDetailsRequest $request, Invoice $invoice): InvoiceResource
    {
        return InvoiceResource::make($this->service->updateDetails($invoice, $request->toDto()));
    }

    public function updatePrices(UpdateInvoicePricesRequest $request, Invoice $invoice): InvoiceResource
    {
        return InvoiceResource::make($this->service->adjustPrices($invoice, $request->toDto()));
    }

    public function finalize(FinalizeInvoiceRequest $request, Invoice $invoice): InvoiceResource
    {
        return InvoiceResource::make(
            $this->service->finalize($invoice, $request->toPaymentPlan(), $request->user()->id)
        );
    }

    public function cancel(Request $request, Invoice $invoice): InvoiceResource
    {
        return InvoiceResource::make($this->service->cancel($invoice, $request->user()->id));
    }
}