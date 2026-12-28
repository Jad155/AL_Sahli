<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Contracts\Repositories\AiScanRepositoryInterface;
use App\DTOs\AddInvoiceItemData;
use App\DTOs\ProductMatch;
use App\DTOs\ScanOutcome;
use App\Enums\AiScanStatus;
use App\Enums\Currency;
use App\Enums\PriceTier;
use App\Enums\StockSource;
use App\Models\AiScan;
use App\Models\Invoice;
use App\Support\ErrorCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/** إضافة صنف للفاتورة بالصورة (ذكاء اصطناعي) أو بالباركود => يُنقص المخزون */
class AiScanService
{
    public function __construct(
        private readonly ProductLookupService $lookup,
        private readonly AiScanRepositoryInterface $scans,
        private readonly InvoiceService $invoices,
    ) {}

    /** يتعرف على الصنف (صورة أو باركود)، ويضيفه للفاتورة تلقائياً إن كانت الثقة كافية */
    public function scanAndAdd(
        Invoice $invoice,
        ?UploadedFile $image,
        ?string $barcode,
        int $quantity,
        ?float $adjustedPrice,
        Currency $currency,
        int $userId,
        ?PriceTier $priceTier = null,
        ?int $productUnitId = null,
    ): ScanOutcome {
        $this->invoices->ensureEditable($invoice);

        // 1) بالباركود: مطابقة مؤكدة => إضافة مباشرة
        if ($barcode !== null && $barcode !== '') {
            $match = $this->lookup->byBarcode($barcode);

            $invoice = $this->invoices->addItem($invoice, new AddInvoiceItemData(
                productId: $match->product->id,
                barcode: null,
                quantity: $quantity,
                adjustedUnitPrice: $adjustedPrice,
                currency: $currency,
                actorId: $userId,
                stockSource: StockSource::Invoice,
                priceTier: $priceTier,
                productUnitId: $productUnitId ?? $match->unit?->id,
            ));

            return new ScanOutcome(
                AiScanStatus::AutoAdded, null, $match->product, collect(), $invoice,
                $match->method, 1.0, $quantity, $this->baseQuantity($match, $productUnitId, $quantity),
            );
        }

        if ($image === null) {
            throw ValidationException::withMessages(['image' => 'أرسل صورة الصنف أو الباركود.']);
        }

        // 2) بالصورة عبر الذكاء الاصطناعي
        $match = $this->lookup->byImage($image);
        $autoAdd = $match->isConfident((float) config('ai.auto_add_confidence'));

        $candidates = $match->product !== null && ! $autoAdd
            ? collect([$match->product])->merge($match->candidates)->values()
            : $match->candidates;

        $path = $image->store('ai-scans', 'local');

        try {
            if ($autoAdd) {
                $invoice = $this->invoices->addItem($invoice, new AddInvoiceItemData(
                    productId: $match->product->id,
                    barcode: null,
                    quantity: $quantity,
                    adjustedUnitPrice: $adjustedPrice,
                    currency: $currency,
                    actorId: $userId,
                    stockSource: StockSource::Ai,
                    priceTier: $priceTier,
                    productUnitId: $productUnitId ?? $match->unit?->id,
                ));
            }
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);

            throw $e;
        }

        $status = match (true) {
            $autoAdd => AiScanStatus::AutoAdded,
            $candidates->isNotEmpty() => AiScanStatus::NeedsConfirmation,
            default => AiScanStatus::NotFound,
        };

        $scan = $this->scans->create([
            'user_id' => $userId,
            'invoice_id' => $invoice->id,
            'product_id' => $match->product?->id,
            'image_path' => $path,
            'status' => $status,
            'confidence' => $match->confidence,
            'quantity' => $quantity,
            'barcode_read' => $match->barcodeRead,
            'candidate_ids' => $match->productIds(),
            'reason' => $match->reason,
        ]);

        return new ScanOutcome(
            $status, $scan, $match->product, $candidates, $autoAdd ? $invoice : null,
            $match->method, $match->confidence, $quantity, $this->baseQuantity($match, $productUnitId, $quantity),
        );
    }

    /** كم نقص من المخزون (بالوحدة الأساسية) */
    private function baseQuantity(ProductMatch $match, ?int $productUnitId, int $quantity): int
    {
        $unit = $productUnitId === null ? $match->unit : $match->product?->units->firstWhere('id', $productUnitId);

        return $quantity * ($unit->factor ?? 1);
    }

    /** تأكيد المستخدم لمرشح من نتيجة مسح لم تُضَف تلقائياً */
    public function confirm(Invoice $invoice, AiScan $scan, int $productId, ?int $quantity, int $userId, ?PriceTier $priceTier = null, ?int $productUnitId = null): Invoice
    {
        abort_unless((int) $scan->invoice_id === (int) $invoice->id, 404, 'عملية المسح لا تتبع هذه الفاتورة.');

        if ($scan->status !== AiScanStatus::NeedsConfirmation) {
            throw BusinessException::rule(
                ErrorCode::SCAN_ALREADY_HANDLED, 'scan', 'تم التعامل مع عملية المسح هذه مسبقاً.'
            );
        }

        $invoice = $this->invoices->addItem($invoice, new AddInvoiceItemData(
            productId: $productId,
            barcode: null,
            quantity: $quantity ?? $scan->quantity,
            adjustedUnitPrice: null,
            currency: Currency::Usd,
            actorId: $userId,
            stockSource: StockSource::Ai,
            priceTier: $priceTier,
            productUnitId: $productUnitId,
        ));

        $this->scans->update($scan, ['status' => AiScanStatus::Confirmed, 'product_id' => $productId]);

        return $invoice;
    }
}
