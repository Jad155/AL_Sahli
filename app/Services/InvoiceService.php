<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Support\ErrorCode;
use App\Contracts\Repositories\InvoiceRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\DTOs\AddInvoiceItemData;
use App\DTOs\AdjustInvoicePricesData;
use App\DTOs\CreateInvoiceData;
use App\DTOs\InvoiceDetailsData;
use App\DTOs\PaymentData;
use App\DTOs\PaymentPlanData;
use App\DTOs\StartInvoiceData;
use App\DTOs\StockChangeData;
use App\DTOs\UpdateInvoiceItemData;
use App\Enums\Currency;
use App\Enums\InvoiceAuditAction;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMode;
use App\Enums\PaymentStatus;
use App\Enums\PriceTier;
use App\Enums\StockMovementType;
use App\Enums\StockSource;
use App\Enums\UserRole;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\User;
use App\Support\Amount;
use App\Support\LinePrice;
use App\Support\MoneyText;
use App\Support\PriceName;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    private const DRAFT_EXPIRED = 'انتهت مدة الفاتورة المسودة، افتح فاتورة جديدة.';

    public function __construct(
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly ProductRepositoryInterface $products,
        private readonly StockService $stock,
        private readonly PaymentService $payments,
        private readonly CurrencyConverter $converter,
        private readonly ConnectionInterface $db,
        private readonly CategoryFilter $categories,
        private readonly ProductUnitService $units,
    ) {}

    /** السوبر أدمن والأدمن: كل الفواتير. الوركر: فواتيره بس (مهما كانت الفلاتر). */
    public function list(array $filters, int $perPage, User $viewer): LengthAwarePaginator
    {
        if (! $viewer->role->canViewAllInvoices()) {
            $filters['seller_id'] = $viewer->id;
        }

        return $this->invoices->paginate($this->categories->resolve($filters), $perPage);
    }

    /** البحث عن فاتورة برقمها (للمرتجعات وتسديد الديون) */
    public function findByNumber(string $number, User $viewer): Invoice
    {
        $invoice = $this->invoices->findByNumber($number)
            ?? throw new BusinessException('لا توجد فاتورة بهذا الرقم.', ErrorCode::NOT_FOUND, 404);

        $this->assertCanView($invoice, $viewer);

        return $this->invoices->loadDetails($invoice);
    }

    public function assertCanView(Invoice $invoice, User $viewer): void
    {
        abort_unless(
            $viewer->role->canViewAllInvoices() || (int) $invoice->seller_id === (int) $viewer->id,
            403,
            'هذه الفاتورة ليست لك، يمكنك عرض الفواتير التي بعتها فقط.'
        );
    }

    public function show(Invoice $invoice): Invoice
    {
        return $this->invoices->loadDetails($invoice);
    }

    /** يفتح مسودة فاتورة (سلة بيع) بسعر الصرف الحالي */
    public function startDraft(StartInvoiceData $data): Invoice
    {
        $invoice = $this->invoices->create([
            'customer_id' => $data->customerId,
            'seller_id' => $data->sellerId,
            'price_tier' => $data->priceTier ?? PriceTier::First,
            'exchange_rate' => $this->converter->rate(),
            'status' => InvoiceStatus::Draft,
            'expires_at' => $this->draftExpiry(),
            'notes' => $data->notes,
        ]);

        return $this->invoices->loadDetails($invoice);
    }

    /** فاتورة كاملة بطلب واحد (مسودة ← بنود ← إنهاء مع الدفع) */
    public function create(CreateInvoiceData $data): Invoice
    {
        return $this->db->transaction(function () use ($data) {
            $invoice = $this->startDraft(new StartInvoiceData(
                $data->customerId, $data->sellerId, $data->priceTier, $data->notes
            ));

            foreach (array_values($data->items) as $index => $item) {
                try {
                    $invoice = $this->addItem($invoice, new AddInvoiceItemData(
                        productId: $item->productId,
                        barcode: null,
                        quantity: $item->quantity,
                        adjustedUnitPrice: $item->adjustedUnitPrice,
                        currency: $data->currency,
                        actorId: $data->sellerId,
                        priceTier: $item->priceTier,
                        productUnitId: $item->productUnitId,
                    ));
                } catch (BusinessException $e) {
                    // الخطأ على بند معيّن => المفتاح items.{index}.quantity / items.{index}.adjusted_unit_price
                    throw $e->withFieldPrefix("items.{$index}");
                }
            }

            return $this->finalize($invoice, $data->payment, $data->sellerId);
        });
    }

    /** يضيف صنفاً ويخصم المخزون فوراً. نفس الصنف بنفس الوحدة مرة ثانية يزيد كميته. */
    public function addItem(Invoice $invoice, AddInvoiceItemData $data): Invoice
    {
        return $this->db->transaction(function () use ($invoice, $data) {
            $invoice = $this->lockEditable($invoice);

            [$product, $unit] = $this->resolveProduct($data);
            $this->assertSellable($product);
            $priced = $product->inUnit($unit); // أسعار وتكلفة الوحدة
            $factor = $unit->factor ?? 1;

            $this->applyStock(
                $invoice, $product->id, -$data->quantity * $factor, StockMovementType::Sale,
                $data->stockSource, $data->actorId, "فاتورة {$invoice->invoice_number}"
            );

            $rate = (float) $invoice->exchange_rate;
            $existing = $this->invoices->findItemByProduct($invoice, $product->id, $unit);
            $tier = $data->priceTier ?? $existing?->price_tier ?? $invoice->price_tier;
            $listPrice = $existing !== null && $tier === $existing->price_tier
                ? LinePrice::ofLine($existing)
                : LinePrice::fromProduct($priced, $tier, $rate);
            $adjusted = $data->adjustedUnitPrice === null
                ? null
                : LinePrice::typed($data->adjustedUnitPrice, $data->currency, $rate, $priced);

            if ($adjusted !== null) {
                $this->assertNotBelowCost(
                    $this->converter->toUsd($data->adjustedUnitPrice, $data->currency, $rate),
                    $priced->cost_price_usd, $data->actorId, 'adjusted_unit_price', $factor
                );
                $this->assertNotBelowMinPrice($adjusted, $listPrice, $priced, $tier, $data->actorId, $data->currency);
            }

            if ($existing !== null) {
                $changes = ['quantity' => $existing->quantity + $data->quantity] + ProductUnit::lineColumns($unit);

                // نفس المنتج مرة تانية مع فئة سعر مختلفة: السطر كلو بياخد السعر الجديد
                if ($data->priceTier !== null && $data->priceTier !== $existing->price_tier) {
                    $changes += $this->tierChange($invoice, $priced, $data->priceTier);
                }

                $this->invoices->updateItem($existing, array_merge($changes, $adjusted?->adjusted() ?? []));
            } else {
                $this->invoices->createItem($invoice, [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'quantity' => $data->quantity,
                    'price_tier' => $tier,
                    'cost_price_usd' => $priced->cost_price_usd, // تكلفة وحدة السطر. null = مو معروفة
                ] + ProductUnit::lineColumns($unit) + $listPrice->real() + ($adjusted ?? $listPrice)->adjusted());
            }

            $this->auditEdit($invoice, $data->actorId, $data->reason);

            return $this->recalculate($invoice);
        });
    }

    public function updateItem(Invoice $invoice, InvoiceItem $item, UpdateInvoiceItemData $data): Invoice
    {
        return $this->db->transaction(function () use ($invoice, $item, $data) {
            $this->assertItemBelongs($invoice, $item);
            $invoice = $this->lockEditable($invoice);
            $item->refresh();

            $unit = $data->productUnitId === null ? null : $this->units->forLine($item->product, $data->productUnitId);
            $newUnit = $unit !== null && ($unit->id !== $item->product_unit_id || $unit->factor !== $item->unit_factor);
            $priced = $newUnit ? $item->product->inUnit($unit) : $item->pricedProduct();
            $factor = $newUnit ? $unit->factor : $item->unit_factor;
            $quantity = $data->quantity ?? $item->quantity;
            $tier = $data->priceTier ?? $item->price_tier;
            $changes = [];

            if ($newUnit) {
                $changes = $this->unitChange($invoice, $item, $unit, $tier);
            } elseif ($tier !== $item->price_tier) {
                $this->assertFactorNotChanged($item);
                $changes = $this->tierChange($invoice, $priced, $tier);
            }

            // الفرق بالوحدة الأساسية: الكمية أو الوحدة أو التنين تغيّروا
            $delta = $quantity * $factor - $item->baseQuantity();

            if ($delta !== 0) {
                $this->applyStock(
                    $invoice, $item->product_id, -$delta,
                    $delta > 0 ? StockMovementType::Sale : StockMovementType::Return,
                    StockSource::Invoice, $data->actorId, "تعديل كمية في فاتورة {$invoice->invoice_number}"
                );
            }

            if ($quantity !== $item->quantity) {
                $changes['quantity'] = $quantity;
            }

            if ($data->adjustedUnitPrice !== null) {
                $rate = (float) $invoice->exchange_rate;
                $this->assertNotBelowCost(
                    $this->converter->toUsd($data->adjustedUnitPrice, $data->currency, $rate),
                    $newUnit ? $priced->cost_price_usd : $item->cost_price_usd, $data->actorId, 'adjusted_unit_price', $factor
                );

                $adjusted = LinePrice::typed($data->adjustedUnitPrice, $data->currency, $rate, $priced);
                $listPrice = isset($changes['price_tier']) ? LinePrice::fromProduct($priced, $tier, $rate) : LinePrice::ofLine($item);
                $this->assertNotBelowMinPrice($adjusted, $listPrice, $priced, $tier, $data->actorId, $data->currency);

                $changes = array_merge($changes, $adjusted->adjusted());
            }

            if ($changes !== []) {
                $this->invoices->updateItem($item, $changes);
                $this->auditEdit($invoice, $data->actorId, $data->reason);
            }

            return $this->recalculate($invoice);
        });
    }

    public function removeItem(Invoice $invoice, InvoiceItem $item, int $actorId, ?string $reason = null): Invoice
    {
        return $this->db->transaction(function () use ($invoice, $item, $actorId, $reason) {
            $this->assertItemBelongs($invoice, $item);
            $invoice = $this->lockEditable($invoice);
            $item->refresh();

            $this->applyStock(
                $invoice, $item->product_id, $item->baseQuantity(), StockMovementType::Return,
                StockSource::Invoice, $actorId, "حذف بند من فاتورة {$invoice->invoice_number}"
            );

            $this->invoices->deleteItem($item);
            $this->auditEdit($invoice, $actorId, $reason);

            return $this->recalculate($invoice);
        });
    }

    public function updateDetails(Invoice $invoice, InvoiceDetailsData $data): Invoice
    {
        $this->ensureEditable($invoice);

        $changes = $data->changes;

        // الفاتورة النهائية: يُسمح فقط بربط زبون لفاتورة بلا زبون
        if (array_key_exists('customer_id', $changes)
            && $invoice->status !== InvoiceStatus::Draft
            && $invoice->customer_id !== null
            && (int) $changes['customer_id'] !== (int) $invoice->customer_id) {
            throw BusinessException::rule(
                ErrorCode::CUSTOMER_CHANGE_FORBIDDEN, 'customer_id', 'لا يمكن تغيير زبون فاتورة نهائية.'
            );
        }

        // فئة السعر على مستوى الفاتورة بتنحط على كل السطور (بالمسودة بس). تغيير الزبون ما بيغيّر أي سعر.
        $tier = isset($changes['price_tier']) ? PriceTier::from($changes['price_tier']) : null;
        unset($changes['price_tier']);

        if ($invoice->status !== InvoiceStatus::Draft) {
            if ($tier !== null && $tier !== $invoice->price_tier) {
                throw $this->tierIsDraftOnly();
            }
            $tier = null;
        }

        return $this->db->transaction(function () use ($invoice, $changes, $tier, $data) {
            $invoice = $this->lockEditable($invoice);
            $this->invoices->update($invoice, $changes + ($tier !== null ? ['price_tier' => $tier] : []));
            $this->auditEdit($invoice, $data->actorId, $data->reason);

            return $tier !== null ? $this->applyTierToAllItems($invoice, $tier, $data->actorId) : $this->invoices->loadDetails($invoice);
        });
    }

    /** إنهاء المسودة مع تحديد الدفع: كامل أو دين */
    public function finalize(Invoice $invoice, PaymentPlanData $plan, int $actorId): Invoice
    {
        return $this->db->transaction(function () use ($invoice, $plan, $actorId) {
            $invoice = $this->invoices->lockForUpdate($invoice->id);
            $this->assertDraftUsable($invoice);

            if ($invoice->status !== InvoiceStatus::Draft) {
                throw new BusinessException('يمكن إنهاء المسودات فقط.', ErrorCode::DRAFT_NOT_FOUND, 404);
            }

            if ($invoice->items()->doesntExist()) {
                throw BusinessException::rule(ErrorCode::INVOICE_EMPTY, 'items', 'لا يمكن إنهاء فاتورة فارغة.');
            }

            $this->assertPricesAllowed($invoice, $actorId);

            $payment = $this->resolvePayment($invoice, $plan, $actorId);

            $this->invoices->update($invoice, [
                'status' => InvoiceStatus::Final,
                'finalized_at' => now(),
                'expires_at' => null,
                'paid_usd' => 0,
                'paid_syp' => 0,
                'payment_status' => PaymentStatus::resolve($invoice->total(), Amount::zero()),
                'due_date' => $plan->mode === PaymentMode::Full ? null : $plan->dueDate,
            ]);

            if ($payment !== null) {
                $this->payments->payInvoice($invoice, $payment);
            }

            return $this->invoices->loadDetails($invoice->refresh());
        });
    }

    /** تعديل الأسعار المعدّلة فقط. جدول المنتجات لا يُمسّ أبداً. */
    public function adjustPrices(Invoice $invoice, AdjustInvoicePricesData $data, User $actor): Invoice
    {
        return $this->db->transaction(function () use ($invoice, $data, $actor) {
            $invoice = $this->lockEditable($invoice);
            $invoice->load(['items.product', 'items.productUnit.unit']);
            $rate = (float) $invoice->exchange_rate;

            foreach ($data->prices as $itemId => $price) {
                /** @var InvoiceItem|null $item */
                $item = $invoice->items->firstWhere('id', $itemId);

                if ($item === null) {
                    throw BusinessException::rule(
                        ErrorCode::ITEM_NOT_IN_INVOICE, 'items', "البند رقم {$itemId} لا يتبع هذه الفاتورة."
                    );
                }

                $priceUsd = $this->converter->toUsd($price, $data->currency, $rate);
                $field = 'items.'.array_search($itemId, array_keys($data->prices), true).'.adjusted_unit_price';
                $this->assertNotBelowCost($priceUsd, $item->cost_price_usd, $actor, $field, $item->unit_factor);

                $priced = $item->pricedProduct();
                $adjusted = LinePrice::typed($price, $data->currency, $rate, $priced);
                $this->assertNotBelowMinPrice(
                    $adjusted, LinePrice::ofLine($item), $priced, $item->price_tier, $actor, $data->currency, $field
                );

                $this->invoices->updateItem($item, $adjusted->adjusted());
            }

            $this->auditEdit($invoice, $actor->id, $data->reason);

            return $this->recalculate($invoice);
        });
    }

    /**
     * إلغاء مع إرجاع المخزون:
     * - المسودة: صاحبها (أو الأدمن)، والسبب اختياري.
     * - النهائية: السوبر أدمن بس، والسبب إجباري، وممنوع إذا عليها دفعات أو مرتجعات.
     */
    public function cancel(Invoice $invoice, User $actor, ?string $reason): Invoice
    {
        return $this->db->transaction(function () use ($invoice, $actor, $reason) {
            $invoice = $this->invoices->lockForUpdate($invoice->id);
            $this->assertDraftUsable($invoice);

            if ($invoice->status !== InvoiceStatus::Draft) {
                if (! $actor->role->canEditFinalInvoices()) {
                    throw new BusinessException('إلغاء الفاتورة بعد إنهائها متاح للمدير العام فقط.', ErrorCode::FORBIDDEN, 403);
                }

                $this->ensureEditable($invoice);

                if (blank($reason)) {
                    throw BusinessException::rule(ErrorCode::VALIDATION_FAILED, 'reason', 'اكتب سبب إلغاء الفاتورة.');
                }

                if (! $invoice->paid()->isSettled()) {
                    throw BusinessException::rule(
                        ErrorCode::INVOICE_HAS_PAYMENTS, 'invoice', 'على الفاتورة دفعات مسجّلة. أبطِل الدفعات أولاً (المدير العام) ثم ألغِ الفاتورة.'
                    );
                }
            }

            $this->releaseStock($invoice, $actor->id, "إلغاء فاتورة {$invoice->invoice_number}");
            $this->invoices->update($invoice, ['status' => InvoiceStatus::Cancelled]);
            $this->invoices->audit($invoice, InvoiceAuditAction::Cancel, $actor->id, $reason);

            return $this->invoices->loadDetails($invoice);
        });
    }

    /** إلغاء كل المسودات يلي خلصت مدتها (من الـ scheduler). بيرجع عددها. */
    public function expireDueDrafts(): int
    {
        return $this->invoices->expiredDraftIds()->filter(fn (int $id) => $this->expireDraft($id))->count();
    }

    /** المسودة الملغاة أو يلي خلصت مدتها: 404 draft_not_found. (إذا لسا ما مرق عليها الـ scheduler منلغيها هون) */
    public function assertDraftUsable(Invoice $invoice): void
    {
        if ($invoice->isExpiredDraft()) {
            // ضمن transaction شغّالة الإلغاء بينرجع مع الخطأ، والـ scheduler بيكمّلها
            $this->expireDraft($invoice->id);

            throw new BusinessException(self::DRAFT_EXPIRED, ErrorCode::DRAFT_NOT_FOUND, 404);
        }

        if ($invoice->isCancelledDraft()) {
            throw new BusinessException(
                $invoice->expires_at?->isPast() ? self::DRAFT_EXPIRED : 'أُلغيت هذه المسودة، افتح فاتورة جديدة.',
                ErrorCode::DRAFT_NOT_FOUND,
                404,
            );
        }
    }

    private function expireDraft(int $id): bool
    {
        return $this->db->transaction(function () use ($id) {
            $invoice = $this->invoices->lockForUpdate($id);

            // ممكن انتهت أو انلغت بين القراءة والقفل
            if (! $invoice->isExpiredDraft()) {
                return false;
            }

            $this->releaseStock($invoice, null, "انتهت مدة المسودة {$invoice->invoice_number}");
            $this->invoices->update($invoice, ['status' => InvoiceStatus::Cancelled]);
            $this->invoices->audit($invoice, InvoiceAuditAction::Expire, null, null);

            return true;
        });
    }

    private function draftExpiry(): ?CarbonInterface
    {
        $ttl = (int) config('invoices.draft_ttl_minutes');

        return $ttl > 0 ? now()->addMinutes($ttl) : null;
    }

    private function releaseStock(Invoice $invoice, ?int $actorId, string $note): void
    {
        foreach ($invoice->load('items')->items as $item) {
            $this->applyStock(
                $invoice, $item->product_id, $item->baseQuantity(), StockMovementType::Return, StockSource::Invoice, $actorId, $note
            );
        }
    }

    /** يقفل الفاتورة ويتأكد إنها لسا قابلة للتعديل (حتى ما يتداخل تعديل مع إنهاء أو إلغاء) */
    private function lockEditable(Invoice $invoice): Invoice
    {
        $invoice = $this->invoices->lockForUpdate($invoice->id);
        $this->ensureEditable($invoice);

        return $invoice;
    }

    /** تعديل الفاتورة النهائية بينكتب بسجلها. المسودة لا. */
    private function auditEdit(Invoice $invoice, int $actorId, ?string $reason): void
    {
        if ($invoice->status === InvoiceStatus::Final) {
            $this->invoices->audit($invoice, InvoiceAuditAction::Edit, $actorId, $reason);
        }
    }

    public function ensureEditable(Invoice $invoice): void
    {
        $this->assertDraftUsable($invoice);

        if ($invoice->status === InvoiceStatus::Cancelled) {
            throw BusinessException::rule(ErrorCode::INVOICE_CANCELLED, 'invoice', 'لا يمكن تعديل فاتورة ملغاة.');
        }

        if ($invoice->status === InvoiceStatus::Replaced) {
            throw BusinessException::rule(
                ErrorCode::INVOICE_REPLACED, 'invoice', 'أُلغيت هذه الفاتورة وصدرت بدلاً منها فاتورة جديدة، استخدم الفاتورة الجديدة.'
            );
        }

        if ((float) $invoice->returned_usd > 0) {
            throw BusinessException::rule(
                ErrorCode::INVOICE_HAS_RETURNS, 'invoice', 'لا يمكن تعديل فاتورة عليها مرتجعات.'
            );
        }
    }

    private function resolvePayment(Invoice $invoice, PaymentPlanData $plan, int $actorId): ?PaymentData
    {
        if ($plan->mode === PaymentMode::Debt) {
            if ($invoice->customer_id === null) {
                throw BusinessException::rule(
                    ErrorCode::CUSTOMER_REQUIRED, 'customer_id', 'اربط الفاتورة بزبون قبل البيع بالدين أو بدفعة جزئية.'
                );
            }

            return null;
        }

        $due = $invoice->total();

        if ($due->isSettled()) {
            return null;
        }

        return new PaymentData(
            $this->payments->fullAmount($due, $plan->currency), $plan->currency, $plan->method, $plan->note, $actorId
        );
    }

    /** @return array{Product, ?ProductUnit} الوحدة: المبعوتة، وإلا وحدة الباركود، وإلا الأساسية */
    private function resolveProduct(AddInvoiceItemData $data): array
    {
        if ($data->productId !== null) {
            $product = $this->products->find($data->productId);

            return [$product, $this->units->forLine($product, $data->productUnitId)];
        }

        if ($data->barcode !== null) {
            $scanned = $this->products->findByBarcode($data->barcode)
                ?? throw new BusinessException('لا يوجد منتج بهذا الباركود.', ErrorCode::PRODUCT_NOT_FOUND, 404);

            return [$scanned->product, $this->units->forLine($scanned->product, $data->productUnitId ?? $scanned->unit?->id)];
        }

        throw ValidationException::withMessages(['product_id' => 'حدد product_id أو barcode.']);
    }

    private function applyStock(
        Invoice $invoice,
        int $productId,
        int $quantity,
        StockMovementType $type,
        StockSource $source,
        ?int $actorId,
        string $note,
    ): void {
        $this->stock->apply(new StockChangeData(
            productId: $productId,
            quantity: $quantity,
            type: $type,
            source: $source,
            userId: $actorId,
            invoiceId: $invoice->id,
            note: $note,
        ));
    }

    private function recalculate(Invoice $invoice): Invoice
    {
        $invoice->load('items');

        $real = $invoice->items->reduce(fn (Amount $sum, InvoiceItem $i) => $sum->plus($i->realTotal()), Amount::zero());
        $adjusted = $invoice->items->reduce(fn (Amount $sum, InvoiceItem $i) => $sum->plus($i->adjustedTotal()), Amount::zero());
        $paid = $invoice->paid();

        if ($paid->usd > 0 || $paid->syp > 0) {
            if (! $this->payments->reallocate($invoice, $adjusted)) {
                throw BusinessException::rule(
                    ErrorCode::TOTAL_BELOW_PAID, 'invoice', 'لا يمكن تخفيض إجمالي الفاتورة إلى أقل من المبلغ المدفوع عليها. أبطِل دفعة أولاً (المدير العام).'
                );
            }

            $paid = $this->payments->allocated($invoice);
        }

        $isFinal = $invoice->status === InvoiceStatus::Final;
        $status = $isFinal ? PaymentStatus::resolve($adjusted, $paid) : PaymentStatus::Unpaid;

        if ($isFinal && $invoice->customer_id === null && $status !== PaymentStatus::Paid) {
            throw new BusinessException(
                'هذا التعديل يترك مبلغاً غير مدفوع على فاتورة بلا زبون. اربطها بزبون أولاً.',
                ErrorCode::CUSTOMER_REQUIRED,
            );
        }

        $this->invoices->update($invoice, [
            'real_total_usd' => $real->usd,
            'adjusted_total_usd' => $adjusted->usd,
            'real_total_syp' => $real->syp,
            'adjusted_total_syp' => $adjusted->syp,
            'paid_usd' => $paid->usd,
            'paid_syp' => $paid->syp,
            'payment_status' => $status,
        ]);

        return $this->invoices->loadDetails($invoice);
    }

    /** سطر تبدّل من سعر أول لثاني (أو العكس): بياخد سعر القائمة الجديد */
    private function tierChange(Invoice $invoice, Product $product, PriceTier $tier): array
    {
        if ($invoice->status !== InvoiceStatus::Draft) {
            throw $this->tierIsDraftOnly();
        }

        $price = LinePrice::fromProduct($product, $tier, (float) $invoice->exchange_rate);

        return ['price_tier' => $tier] + $price->real() + $price->adjusted();
    }

    /** سطر تبدّلت وحدته: بياخد اسم ومعامل وتكلفة وسعر قائمة الوحدة الجديدة */
    private function unitChange(Invoice $invoice, InvoiceItem $item, ProductUnit $unit, PriceTier $tier): array
    {
        if ($invoice->status !== InvoiceStatus::Draft) {
            throw BusinessException::rule(
                ErrorCode::UNIT_DRAFT_ONLY, 'product_unit_id', 'يمكن تبديل وحدة السطر في المسودة فقط.'
            );
        }

        $other = $this->invoices->findItemByProduct($invoice, $item->product_id, $unit);

        if ($other !== null && $other->id !== $item->id) {
            throw BusinessException::rule(
                ErrorCode::UNIT_ALREADY_IN_INVOICE, 'product_unit_id',
                "المنتج «{$item->product_name}» موجود في الفاتورة بوحدة «{$unit->unit->name}». عدّل كمية ذلك السطر."
            );
        }

        $priced = $item->product->inUnit($unit);
        $price = LinePrice::fromProduct($priced, $tier, (float) $invoice->exchange_rate);

        return ProductUnit::lineColumns($unit)
            + ['price_tier' => $tier, 'cost_price_usd' => $priced->cost_price_usd]
            + $price->real() + $price->adjusted();
    }

    /** سعر العلبة الحالي هو للمعامل الجديد، فما منحطه على سطر بالمعامل القديم */
    private function assertFactorNotChanged(InvoiceItem $item): void
    {
        if ($item->hasOldFactor()) {
            throw BusinessException::rule(
                ErrorCode::UNIT_CHANGED, 'price_tier',
                "تغيّر عدد القطع في وحدة «{$item->unit_name}» للمنتج «{$item->product_name}» بعد إضافة السطر. اختر الوحدة من جديد ثم بدّل السعر."
            );
        }
    }

    private function tierIsDraftOnly(): BusinessException
    {
        return BusinessException::rule(
            ErrorCode::PRICE_TIER_DRAFT_ONLY, 'price_tier', 'يمكن تبديل فئة السعر في المسودة فقط. في الفاتورة النهائية عدّل السعر نفسه.'
        );
    }

    /** فئة سعر وحدة لكل سطور المسودة (السطر يلي سعره معدّل بالإيد بيضل سعره متل ما هو) */
    private function applyTierToAllItems(Invoice $invoice, PriceTier $tier, int $actorId): Invoice
    {
        foreach ($invoice->load(['items.product', 'items.productUnit.unit'])->items as $item) {
            if ($tier !== $item->price_tier) {
                $this->assertFactorNotChanged($item);
            } elseif ($item->hasOldFactor()) {
                continue; // على نفس الفئة وبسعره القديم
            }

            $priced = $item->pricedProduct();
            $price = LinePrice::fromProduct($priced, $tier, (float) $invoice->exchange_rate);
            $onListPrice = LinePrice::isListPrice($item);

            if (! $onListPrice) {
                $this->assertNotBelowMinPrice(LinePrice::ofLine($item, adjusted: true), $price, $priced, $tier, $actorId, field: 'price_tier');
            }

            $this->invoices->updateItem($item, ['price_tier' => $tier] + $price->real() + ($onListPrice ? $price->adjusted() : []));
        }

        return $this->recalculate($invoice);
    }

    /**
     * سعر البيع أقل من سعر التكلفة: مسموح للسوبر أدمن بس.
     * الرسالة بدون أي رقم (ما منكشف التكلفة للوركر). التكلفة null = مو معروفة، فما في شي نقارن فيه.
     */
    private function assertNotBelowCost(float $priceUsd, float|string|null $costUsd, User|int $actor, string $field, int $factor = 1): void
    {
        // تكلفة القطعة مقرّبة لـ 4 خانات، والفرق بيتضاعف مع معامل الوحدة
        if ($costUsd === null || $priceUsd >= (float) $costUsd - 0.00005 * $factor || $this->roleOf($actor)?->canSellBelowCost()) {
            return;
        }

        $message = 'السعر أقل من سعر التكلفة، وليس لديك صلاحية البيع بأقل من التكلفة.';

        throw new BusinessException($message, ErrorCode::BELOW_COST, 422, [$field => [$message]]);
    }

    /**
     * السعر أقل من سعر القائمة بعد أقصى خصم مسموح للمنتج: للسوبر أدمن بس.
     * المقارنة بالعملة يلي انكتب فيها السعر (بدون عملة: لازم يكون أقل بالعملتين).
     */
    private function assertNotBelowMinPrice(
        LinePrice $price,
        LinePrice $listPrice,
        Product $product,
        PriceTier $tier,
        User|int $actor,
        ?Currency $currency = null,
        string $field = 'adjusted_unit_price',
    ): void {
        $lowest = $listPrice->lowest($product, $tier);

        if ($price->isAllowed($lowest, $currency) || $this->roleOf($actor)?->canSellBelowMinPrice()) {
            return;
        }

        throw BusinessException::rule(ErrorCode::BELOW_MIN_PRICE, $field, sprintf(
            'أقل سعر مسموح لبيع «%s» ب%s هو %s.',
            $product->name, PriceName::ofProduct($product, $tier), MoneyText::both($lowest->usd, $lowest->syp)
        ));
    }

    /**
     * عند الإنهاء: كل السطور لازم تكون ضمن أقل سعر بصلاحية يلي عم ينهي الفاتورة.
     * (سعر حطّو السوبر أدمن تحت الحد بمسودة، أو حد تغيّر بعد ما انضاف السطر)
     */
    private function assertPricesAllowed(Invoice $invoice, int $actorId): void
    {
        foreach ($invoice->items()->with(['product.category.parent', 'productUnit.unit'])->get() as $item) {
            if ($item->product !== null) {
                $this->assertNotBelowMinPrice(
                    LinePrice::ofLine($item, adjusted: true), LinePrice::ofLine($item),
                    $item->pricedProduct(), $item->price_tier, $actorId, field: 'items'
                );
            }
        }
    }

    private function roleOf(User|int $actor): ?UserRole
    {
        return ($actor instanceof User ? $actor : User::query()->find($actor))?->role;
    }

    private function assertSellable(Product $product): void
    {
        if (! $product->is_active) {
            throw BusinessException::rule(
                ErrorCode::PRODUCT_INACTIVE, 'items', "المنتج «{$product->name}» غير متاح للبيع."
            );
        }
    }

    private function assertItemBelongs(Invoice $invoice, InvoiceItem $item): void
    {
        abort_unless((int) $item->invoice_id === (int) $invoice->id, 404, 'البند لا يتبع هذه الفاتورة.');
    }
}