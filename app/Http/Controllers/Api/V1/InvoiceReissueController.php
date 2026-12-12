<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReissueInvoiceRequest;
use App\Http\Requests\ReturnInvoiceItemRequest;
use App\Http\Requests\SettleInvoiceRequest;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\InvoiceReturnResource;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\InvoiceReissueService;
use App\Services\InvoiceService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class InvoiceReissueController extends Controller
{
    public function __construct(
        private readonly InvoiceReissueService $service,
        private readonly InvoiceService $invoices,
    ) {}

    /** كبسة على عنصر: بينشال من الفاتورة وبيرجع عالمخزون */
    public function returnItem(ReturnInvoiceItemRequest $request, Invoice $invoice, InvoiceItem $item): JsonResponse
    {
        $return = $this->service->returnItem($invoice, $item, $request->quantity(), $request->restock(), $request->base());
        $item->refresh();

        return ApiResponse::success([
            'return' => InvoiceReturnResource::make($return)->resolve($request),
            'invoice' => InvoiceResource::make($this->invoices->show($invoice->refresh()))->resolve($request),
        ], "رجع {$return->items->sum('quantity')} من «{$item->product_name}» عالمخزون. لما تخلص اطلب الفاتورة الجديدة.", 201);
    }

    /** الزبون خلص: إلغاء القديمة وإصدار فاتورة جديدة بالعناصر الباقية (بدون تنقيص المخزون) */
    public function reissue(ReissueInvoiceRequest $request, Invoice $invoice): JsonResponse
    {
        $result = $this->service->reissueAfterReturn($invoice, $request->toDto());

        $message = $result->status === InvoiceStatus::Cancelled
            ? "الزبون رجّع كل العناصر، انلغت الفاتورة {$result->invoice_number}."
            : "انلغت الفاتورة {$invoice->invoice_number} وطلعت الفاتورة الجديدة {$result->invoice_number}.";

        return ApiResponse::success(InvoiceResource::make($result), $message, 201);
    }

    /** تسديد الباقي من الدين وطباعة فاتورة جديدة (بدون تنقيص المخزون) */
    public function settle(SettleInvoiceRequest $request, Invoice $invoice): JsonResponse
    {
        $new = $this->service->settle($invoice, $request->toDto());

        return ApiResponse::success(
            InvoiceResource::make($new),
            "تم التسديد. انلغت الفاتورة {$invoice->invoice_number} وطلعت الفاتورة الجديدة {$new->invoice_number}.",
            201,
        );
    }
}
