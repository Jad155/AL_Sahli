<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AiScanStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmScanRequest;
use App\Http\Requests\ScanInvoiceItemRequest;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\ScanOutcomeResource;
use App\Models\AiScan;
use App\Models\Invoice;
use App\Services\AiScanService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class InvoiceScanController extends Controller
{
    public function __construct(
        private readonly AiScanService $service,
    ) {}

    /** إضافة صنف للفاتورة بالصورة أو الباركود (يُنقص المخزون) */
    public function store(ScanInvoiceItemRequest $request, Invoice $invoice): JsonResponse
    {
        $outcome = $this->service->scanAndAdd(
            $invoice,
            $request->file('image'),
            $request->barcode(),
            $request->quantity(),
            $request->adjustedPrice(),
            $request->currency(),
            $request->user()->id,
        );

        $data = ScanOutcomeResource::make($outcome);

        return match ($outcome->status) {
            AiScanStatus::AutoAdded => ApiResponse::created(
                $data, "تمت إضافة «{$outcome->product->name}» للفاتورة وخصم {$outcome->quantity} من المخزون."
            ),
            AiScanStatus::NeedsConfirmation => ApiResponse::success(
                $data, 'لم نتأكد من الصنف، اختر الصنف الصحيح من المرشحين ثم أكّد.'
            ),
            default => ApiResponse::error('لم يتم التعرف على الصنف في قاعدة البيانات.', 404, $data->resolve($request)),
        };
    }

    public function confirm(ConfirmScanRequest $request, Invoice $invoice, AiScan $scan): JsonResponse
    {
        $invoice = $this->service->confirm(
            $invoice,
            $scan,
            (int) $request->validated('product_id'),
            $request->validated('quantity') !== null ? (int) $request->validated('quantity') : null,
            $request->user()->id,
        );

        return ApiResponse::created(InvoiceResource::make($invoice), 'تم تأكيد الصنف وإضافته للفاتورة.');
    }
}
