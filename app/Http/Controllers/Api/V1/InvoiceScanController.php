<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessException;
use App\Enums\AiScanStatus;
use App\Enums\PriceTier;
use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmScanRequest;
use App\Http\Requests\ScanInvoiceItemRequest;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\ScanOutcomeResource;
use App\Models\AiScan;
use App\Models\Invoice;
use App\Services\AiScanService;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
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
            $request->priceTier(),
            $request->productUnitId(),
        );

        $data = ScanOutcomeResource::make($outcome);

        return match ($outcome->status) {
            AiScanStatus::AutoAdded => ApiResponse::success(
                $data, "تمت إضافة «{$outcome->product->name}» إلى الفاتورة وخصم {$outcome->baseQuantity} من المخزون.", 201
            ),
            AiScanStatus::NeedsConfirmation => ApiResponse::success(
                $data, 'لم نتأكد من الصنف، اختر الصنف الصحيح من المرشحين ثم أكّد.'
            ),
            default => throw new BusinessException('لم يتم التعرف على الصنف في قاعدة البيانات.', ErrorCode::PRODUCT_NOT_FOUND, 404),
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
            PriceTier::tryFrom((string) $request->validated('price_tier')),
            $request->validated('product_unit_id') !== null ? (int) $request->validated('product_unit_id') : null,
        );

        return ApiResponse::success(InvoiceResource::make($invoice), 'تم تأكيد الصنف وإضافته إلى الفاتورة.', 201);
    }
}
