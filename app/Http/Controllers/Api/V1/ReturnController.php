<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessException;
use App\Enums\ReturnScanStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateReturnRequest;
use App\Http\Requests\ScanReturnRequest;
use App\Http\Resources\InvoiceReturnResource;
use App\Http\Resources\ReturnScanOutcomeResource;
use App\Models\Invoice;
use App\Models\InvoiceReturn;
use App\Services\ReturnService;
use App\Http\Requests\ListRequest;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;

class ReturnController extends Controller
{
    public function __construct(
        private readonly ReturnService $service,
    ) {}

    public function index(ListRequest $request): JsonResponse
    {
        return ApiResponse::paginated($this->service->list(
            $request->filters('invoice_id', 'customer_id', 'processed_by', 'date_from', 'date_to', 'category_id', 'category_key'),
            $this->perPage($request),
        ), InvoiceReturnResource::class);
    }

    public function show(InvoiceReturn $invoiceReturn): JsonResponse
    {
        return ApiResponse::success(InvoiceReturnResource::make($this->service->show($invoiceReturn)), ApiResponse::MSG_FETCHED);
    }

    public function forInvoice(Invoice $invoice): JsonResponse
    {
        return ApiResponse::success(InvoiceReturnResource::collection($this->service->forInvoice($invoice)), ApiResponse::MSG_FETCHED);
    }

    /** مرتجع بـ invoice_item_id أو product_id أو barcode (JSON) */
    public function store(CreateReturnRequest $request, Invoice $invoice): JsonResponse
    {
        $return = $this->service->create($invoice, $request->toDto());

        return ApiResponse::success(
            InvoiceReturnResource::make($return),
            "تم تسجيل المرتجع {$return->return_number} وإعادة الكمية للمخزون.",
            201,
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
            ReturnScanStatus::Returned => ApiResponse::success(
                $data, "تم إرجاع {$outcome->quantity} من «{$outcome->match->product->name}» ({$outcome->return->return_number}).", 201
            ),
            ReturnScanStatus::NeedsConfirmation => ApiResponse::success(
                $data, 'لم نتأكد من الصنف، اختر البند الصحيح من candidate_items ثم أرسله إلى /returns.'
            ),
            ReturnScanStatus::NotFound => throw new BusinessException('لم يتم التعرف على أي صنف من أصناف هذه الفاتورة في الصورة.', ErrorCode::PRODUCT_NOT_FOUND, 404),
        };
    }
}
