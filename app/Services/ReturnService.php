<?php

namespace App\Services;

use App\Support\BusinessTime;
use App\Support\ErrorCode;
use App\Exceptions\BusinessException;
use App\Contracts\Repositories\InvoiceRepositoryInterface;
use App\Contracts\Repositories\InvoiceReturnRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\DTOs\CreateReturnData;
use App\DTOs\ReturnItemData;
use App\DTOs\ReturnScanOutcome;
use App\DTOs\StockChangeData;
use App\Enums\Currency;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReturnScanStatus;
use App\Enums\ReturnSettlement;
use App\Enums\StockMovementType;
use App\Enums\StockSource;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceReturn;
use App\Models\ProductUnit;
use App\Support\Amount;
use App\Support\MoneyRounding;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ReturnService
{
    public function __construct(
        private readonly InvoiceReturnRepositoryInterface $returns,
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly StockService $stock,
        private readonly PaymentService $payments,
        private readonly ProductRepositoryInterface $products,
        private readonly ProductLookupService $lookup,
        private readonly ConnectionInterface $db,
        private readonly CategoryFilter $categories,
    ) {}

    public function list(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->returns->paginate($this->categories->resolve($filters), $perPage);
    }

    public function show(InvoiceReturn $return): InvoiceReturn
    {
        return $this->returns->loadDetails($return);
    }

    public function forInvoice(Invoice $invoice): Collection
    {
        return $this->returns->forInvoice($invoice);
    }

    public function create(Invoice $invoice, CreateReturnData $data): InvoiceReturn
    {
        return $this->db->transaction(function () use ($invoice, $data) {
            $invoice = $this->invoices->lockForUpdate($invoice->id);

            $this->assertFinal($invoice);
            $overridden = $this->assertWithinWindow($invoice, $data);

            // 1) تحديد البنود (بالمعرف أو المنتج أو الباركود) والتحقق من الكميات
            //    وحساب القيمة بالسعر الذي دفعه الزبون
            $items = $invoice->items()->get()->keyBy('id');
            $requested = [];   // مجموع الكميات المطلوبة لكل بند (لو تكرر نفس الصنف بطرق مختلفة)
            $lines = [];
            $total = Amount::zero();

            foreach ($data->items as $line) {
                $item = $this->resolveItem($items, $line);

                $requested[$item->id] = ($requested[$item->id] ?? 0) + $line->quantity;
                $available = $item->quantity - $item->returned_quantity;

                if ($requested[$item->id] > $available) {
                    throw BusinessException::rule(
                        ErrorCode::RETURN_QUANTITY_EXCEEDED,
                        'items',
                        $available > 0
                        ? "«{$item->displayName()}»: الكمية المطلوبة {$requested[$item->id]} أكبر من الكمية المتاحة للإرجاع ({$available})."
                        : "«{$item->displayName()}»: تم إرجاع كامل الكمية المباعة مسبقاً."
                    );
                }

                $lines[] = ['item' => $item, 'line' => $line];
                $total = $total->plus($item->adjustedTotal($line->quantity));
            }

            $rate = (float) $invoice->exchange_rate;

            // 2) التسوية: الدين أولاً، ثم الباقي للزبون (دفع أو رصيد)
            $due = $invoice->due();

            // مؤجل: العنصر بيرجع عالمخزون هلق والحساب بيصير لما تطلع الفاتورة الجديدة
            $deferred = $data->settlement === ReturnSettlement::Deferred;

            if (! $deferred && $invoice->returns()->where('deferred', true)->exists()) {
                throw BusinessException::rule(
                    ErrorCode::DEFERRED_RETURN_PENDING, 'settlement', 'توجد أصناف مرتجعة مؤجلة على هذه الفاتورة. أكمل الإرجاع المؤجل ثم أصدر الفاتورة الجديدة.'
                );
            }

            $creditApplied = match (true) {
                $deferred, $due->isSettled() => Amount::zero(),
                // المرتجع غطّى كل الدين
                $total->usd >= $due->usd || $total->syp >= $due->syp => $due,
                default => $total,
            };
            $remainder = $total->minus($creditApplied);

            if ($remainder->usd <= PaymentStatus::TOLERANCE || $deferred) {
                $remainder = Amount::zero();
            }

            $storeCredit = Amount::zero();
            $refund = Amount::zero();
            $refundCurrency = null;
            $refundMethod = null;
            $refundAmount = null;

            if (! $remainder->isSettled()) {
                if ($data->settlement === ReturnSettlement::StoreCredit) {
                    if ($invoice->customer_id === null) {
                        throw BusinessException::rule(
                            ErrorCode::CUSTOMER_REQUIRED, 'settlement', 'الرصيد يتطلب فاتورة مرتبطة بزبون. اختر إعادة المبلغ إلى الزبون.'
                        );
                    }

                    $storeCredit = $remainder;
                } else {
                    $refund = $remainder;
                    $refundCurrency = $data->refundCurrency->value;
                    $refundMethod = $data->refundMethod->value;
                    $refundAmount = $data->refundCurrency === Currency::Syp
                        ? $remainder->syp
                        : $remainder->usd;
                }
            }

            // 3) سجل المرتجع
            $return = $this->returns->create([
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'processed_by' => $data->processedBy,
                'exchange_rate' => $rate,
                'total_usd' => $total->usd,
                'total_syp' => $total->syp,
                'credit_applied_usd' => $creditApplied->usd,
                'credit_applied_syp' => $creditApplied->syp,
                'store_credit_usd' => $storeCredit->usd,
                'store_credit_syp' => $storeCredit->syp,
                'refund_usd' => $refund->usd,
                'refund_syp' => $refund->syp,
                'refund_currency' => $refundCurrency,
                'refund_amount' => $refundAmount,
                'refund_method' => $refundMethod,
                'reason' => $data->reason,
                'window_overridden' => $overridden,
                'deferred' => $deferred,
                'returned_at' => now(),
            ]);

            // 4) البنود + المخزون
            foreach ($lines as ['item' => $item, 'line' => $line]) {
                $this->returns->createItem($return, [
                    'invoice_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->product_name,
                    'unit_name' => $item->unit_name,
                    'unit_factor' => $item->unit_factor,
                    'quantity' => $line->quantity,
                    'restocked' => $line->restock,
                    'real_unit_price_usd' => $item->real_unit_price_usd,
                    'adjusted_unit_price_usd' => $item->adjusted_unit_price_usd,
                    'real_unit_price_syp' => $item->real_unit_price_syp,
                    'adjusted_unit_price_syp' => $item->adjusted_unit_price_syp,
                    'cost_price_usd' => $item->cost_price_usd,
                ]);

                $this->invoices->updateItem($item, [
                    'returned_quantity' => $item->returned_quantity + $line->quantity,
                ]);

                if ($line->restock) {
                    $this->stock->apply(new StockChangeData(
                        productId: $item->product_id,
                        quantity: $item->baseQuantity($line->quantity),
                        type: StockMovementType::Return,
                        source: StockSource::Invoice,
                        userId: $data->processedBy,
                        invoiceId: $invoice->id,
                        note: "مرتجع {$return->return_number}",
                    ));
                }
            }

            // 5) القيود المالية
            $creditPaymentId = null;
            $storeCreditPaymentId = null;

            if ($creditApplied->usd > 0) {
                $creditPaymentId = $this->payments->applyReturnCredit(
                    $invoice, $creditApplied, $data->processedBy, "مرتجع {$return->return_number}"
                )->id;
            }

            if ($storeCredit->usd > 0) {
                $storeCreditPaymentId = $this->payments->grantStoreCredit(
                    (int) $invoice->customer_id, $storeCredit, $rate, $data->processedBy,
                    "رصيد من مرتجع {$return->return_number}"
                )->id;
            }

            $this->invoices->update($invoice, [
                'returned_usd' => MoneyRounding::plus($invoice->returned_usd, $total->usd),
                'returned_syp' => MoneyRounding::plus($invoice->returned_syp, $total->syp),
            ]);

            $this->returns->update($return, [
                'credit_payment_id' => $creditPaymentId,
                'store_credit_payment_id' => $storeCreditPaymentId,
            ]);

            return $this->returns->loadDetails($return);
        });
    }

    /**
     * مرتجع بالصورة (ذكاء اصطناعي) أو بالباركود => يزيد المخزون.
     * البحث بالصورة محصور بأصناف هذه الفاتورة فقط (دقة أعلى).
     */
    public function scan(
        Invoice $invoice,
        ?UploadedFile $image,
        ?string $barcode,
        int $quantity,
        bool $restock,
        CreateReturnData $settings,
    ): ReturnScanOutcome {
        // نتحقق من الفاتورة والمدة قبل استدعاء الذكاء الاصطناعي
        $this->assertFinal($invoice);
        $this->assertWithinWindow($invoice, $settings);

        $items = $invoice->items()->get();

        // 1) بالباركود: مطابقة مؤكدة
        if ($barcode !== null) {
            $match = $this->lookup->byBarcode($barcode);

            $return = $this->create($invoice, $settings->withItems([
                new ReturnItemData(null, $quantity, $restock, barcode: $barcode),
            ]));

            return new ReturnScanOutcome(ReturnScanStatus::Returned, $match, $quantity, $return);
        }

        if ($image === null) {
            throw ValidationException::withMessages(['image' => 'أرسل صورة الصنف المرتجع أو الباركود.']);
        }

        // 2) بالصورة: الكتالوج = أصناف الفاتورة فقط
        $productIds = $items->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $match = $this->lookup->byImage($image, $productIds);

        // العلبة والقطعة من نفس المنتج سطرين: الصورة ما بتفرّق بينهم إلا إذا انقرأ الباركود
        $lines = $match->product === null ? collect() : $this->linesOf($items, $match->product->id, $match->unit);

        if ($lines->count() === 1 && $match->isConfident((float) config('returns.auto_confirm_confidence'))) {
            $return = $this->create($invoice, $settings->withItems([
                new ReturnItemData((int) $lines->first()->id, $quantity, $restock),
            ]));

            return new ReturnScanOutcome(ReturnScanStatus::Returned, $match, $quantity, $return);
        }

        // 3) ثقة منخفضة: نرجع بنود الفاتورة المرشحة ليختار المستخدم
        $candidateIds = $match->productIds();
        $candidates = $items
            ->filter(fn (InvoiceItem $i) => in_array((int) $i->product_id, $candidateIds, true)
                && $i->quantity - $i->returned_quantity > 0)
            ->sortBy(fn (InvoiceItem $i) => array_search((int) $i->product_id, $candidateIds, true))
            ->values();

        return new ReturnScanOutcome(
            $candidates->isEmpty() ? ReturnScanStatus::NotFound : ReturnScanStatus::NeedsConfirmation,
            $match,
            $quantity,
            null,
            $candidates,
        );
    }

    /** يحدد بند الفاتورة من invoice_item_id أو product_id أو barcode */
    private function resolveItem(Collection $items, ReturnItemData $line): InvoiceItem
    {
        if ($line->invoiceItemId !== null) {
            return $items->get($line->invoiceItemId) ?? throw BusinessException::rule(
                ErrorCode::ITEM_NOT_IN_INVOICE, 'items', "البند رقم {$line->invoiceItemId} لا يتبع هذه الفاتورة."
            );
        }

        $productId = $line->productId;
        $label = "رقم {$productId}";
        $unit = null;

        if ($productId === null && $line->barcode !== null) {
            $scanned = $this->products->findByBarcode($line->barcode)
                ?? throw new BusinessException("لا يوجد منتج بالباركود {$line->barcode}.", ErrorCode::PRODUCT_NOT_FOUND, 404);

            $productId = (int) $scanned->product->id;
            $unit = $scanned->unit;
            $label = "«{$scanned->product->inUnit($unit)->name}»";
        }

        if ($productId === null) {
            throw ValidationException::withMessages([
                'items' => 'حدد لكل صنف invoice_item_id أو product_id أو barcode.',
            ]);
        }

        $lines = $this->linesOf($items, $productId, $unit);

        if ($lines->count() > 1) {
            throw BusinessException::rule(
                ErrorCode::RETURN_LINE_AMBIGUOUS, 'items',
                "المنتج «{$lines->first()->product_name}» موجود في هذه الفاتورة بأكثر من وحدة. اختر السطر المرتجع نفسه (invoice_item_id)."
            );
        }

        return $lines->first() ?? throw BusinessException::rule(
            ErrorCode::ITEM_NOT_IN_INVOICE, 'items', "المنتج {$label} غير موجود في هذه الفاتورة."
        );
    }

    /** سطور المنتج. مع وحدة (من الباركود): سطور هالوحدة بس، والأساسية هي كل سطر معامله 1 (حتى يلي انباع قبل تعريف الوحدات) */
    private function linesOf(Collection $items, int $productId, ?ProductUnit $unit): Collection
    {
        return $items->filter(fn (InvoiceItem $i) => (int) $i->product_id === $productId && match (true) {
            $unit === null => true,
            $unit->is_base => $i->unit_factor === 1,
            default => $i->product_unit_id === $unit->id,
        })->values();
    }

    private function assertFinal(Invoice $invoice): void
    {
        if ($invoice->status === InvoiceStatus::Replaced) {
            throw BusinessException::rule(
                ErrorCode::INVOICE_REPLACED, 'invoice', 'أُلغيت هذه الفاتورة وصدرت بدلاً منها فاتورة جديدة، سجّل المرتجع على الفاتورة الجديدة.'
            );
        }

        if ($invoice->status !== InvoiceStatus::Final) {
            throw BusinessException::rule(
                ErrorCode::INVOICE_NOT_FINAL, 'invoice', 'يمكن إرجاع أصناف من الفواتير النهائية فقط.'
            );
        }
    }

    /** يرجع true إن كانت المدة منتهية وتم تجاوزها بصلاحية السوبر أدمن */
    private function assertWithinWindow(Invoice $invoice, CreateReturnData $data): bool
    {
        $days = (int) config('returns.window_days');
        $deadline = $invoice->finalized_at->copy()->setTimezone(BusinessTime::timezone())->addDays($days)->endOfDay();

        if (now()->lte($deadline)) {
            return false;
        }

        if ($data->overrideWindow) {
            if (! $data->canOverrideWindow) {
                throw new BusinessException(
                    'تجاوز مدة الإرجاع متاح للمدير العام فقط.',
                    ErrorCode::RETURN_WINDOW_CLOSED,
                );
            }

            return true;
        }

        throw new BusinessException(
            "انتهت مدة الإرجاع ({$days} يوماً) بتاريخ {$deadline->toDateString()}.",
            ErrorCode::RETURN_WINDOW_CLOSED,
        );
    }
}
