<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReturnScanStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateReturnRequest;
use App\Http\Requests\ScanReturnRequest;
use App\Http\Resources\InvoiceReturnResource;
use App\Http\Resources\ReturnScanOutcomeResource;
use App\Models\Invoice;
use App\Models\InvoiceReturn;
use App\Services\ReturnService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ReturnController extends Controller
{
    public function __construct(
        private readonly ReturnService $service,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return InvoiceReturnResource::collection($this->service->list(
            $request->only(['invoice_id', 'customer_id', 'date_from', 'date_to']),
            $this->perPage($request),
        ));
    }

    public function show(InvoiceReturn $invoiceReturn): InvoiceReturnResource
    {
        return InvoiceReturnResource::make($this->service->show($invoiceReturn));
    }

    public function forInvoice(Invoice $invoice): AnonymousResourceCollection
    {
        return InvoiceReturnResource::collection($this->service->forInvoice($invoice));
    }

    /** مرتجع بـ invoice_item_id أو product_id أو barcode (JSON) */
    public function store(CreateReturnRequest $request, Invoice $invoice): JsonResponse
    {
        $return = $this->service->create($invoice, $request->toDto());

        return ApiResponse::created(
            InvoiceReturnResource::make($return),
            "تم تسجيل المرتجع {$return->return_number} وإعادة الكمية للمخزون."
        );
    }

    /** مرتجع بالصورة أو الباركود (multipart) */
    public function scan(ScanReturnRequest $request, Invoice $invoice): JsonResponse
    {
        $outcome = $this->service->scan(
            $invoice,
            $request->file('image'),
            $request->barcode(),
            $request->quantity(),
            $request->restock(),
            $request->settings(),
        );

        $data = ReturnScanOutcomeResource::make($outcome);

        return match ($outcome->status) {
            ReturnScanStatus::Returned => ApiResponse::created(
                $data, "تم إرجاع {$outcome->quantity} من «{$outcome->match->product->name}» ({$outcome->return->return_number})."
            ),
            ReturnScanStatus::NeedsConfirmation => ApiResponse::success(
                $data, 'لم نتأكد من الصنف، اختر البند الصحيح من candidate_items ثم أرسله إلى /returns.'
            ),
            ReturnScanStatus::NotFound => ApiResponse::error(
                'لم يتم التعرف على أي صنف من أصناف هذه الفاتورة في الصورة.', 404, $data->resolve($request)
            ),
        };
    }
}
