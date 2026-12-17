<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Support\ErrorCode;
use App\Contracts\Repositories\CustomerRepositoryInterface;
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
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMode;
use App\Enums\PaymentStatus;
use App\Enums\PriceTier;
use App\Enums\StockMovementType;
use App\Enums\StockSource;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\User;
use App\Support\SypRounding;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    public function __construct(
        private readonly InvoiceRepositoryInterface $invoices,
        private readonly ProductRepositoryInterface $products,
        private readonly CustomerRepositoryInterface $customers,
        private readonly StockService $stock,
        private readonly PaymentService $payments,
        private readonly CurrencyConverter $converter,
        private readonly ConnectionInterface $db,
    ) {}

    /** السوبر أدمن والأدمن: كل الفواتير. الوركر: فواتيره بس (مهما كانت الفلاتر). */
    public function list(array $filters, int $perPage, User $viewer): LengthAwarePaginator
    {
        if (! $viewer->role->canViewAllInvoices()) {
            $filters['seller_id'] = $viewer->id;
        }

        return $this->invoices->paginate($filters, $perPage);
    }

    /** البحث عن فاتورة برقمها (للمرتجعات وتسديد الديون) */
    public function findByNumber(string $number, User $viewer): Invoice
    {
        $invoice = $this->invoices->findByNumber($number)
            ?? throw new BusinessException('لا يوجد فاتورة بهالرقم.', ErrorCode::NOT_FOUND, 404);

        $this->assertCanView($invoice, $viewer);

        return $this->invoices->loadDetails($invoice);
    }

    public function assertCanView(Invoice $invoice, User $viewer): void
    {
        abort_unless(
            $viewer->role->canViewAllInvoices() || (int) $invoice->seller_id === (int) $viewer->id,
            403,
            'هي الفاتورة مو إلك، بتقدر تشوف بس الفواتير يلي بعتها.'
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
            'price_tier' => $this->resolveTier($data->priceTier, $data->customerId),
            'exchange_rate' => $this->converter->rate(),
            'status' => InvoiceStatus::Draft,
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
                    ));
                } catch (BusinessException $e) {
                    // الخطأ على بند معيّن => المفتاح items.{index}.quantity / items.{index}.adjusted_unit_price
                    throw $e->withFieldPrefix("items.{$index}");
                }
            }

            return $this->finalize($invoice, $data->payment, $data->sellerId);
        });
    }

    /** يضيف صنفاً ويخصم المخزون فوراً. نفس الصنف مرة ثانية يزيد كميته. */
    public function addItem(Invoice $invoice, AddInvoiceItemData $data): Invoice
    {
        return $this->db->transaction(function () use ($invoice, $data) {
            $this->ensureEditable($invoice);

            $product = $this->resolveProduct($data);
            $this->assertSellable($product);

            $this->applyStock(
                $invoice, $product->id, -$data->quantity, StockMovementType::Sale,
                $data->stockSource, $data->actorId, "فاتورة {$invoice->invoice_number}"
            );

            $adjusted = $data->adjustedUnitPrice === null
                ? null
                : $this->converter->toUsd($data->adjustedUnitPrice, $data->currency, (float) $invoice->exchange_rate);

            if ($adjusted !== null) {
                $this->assertNotBelowCost($adjusted, (float) $product->cost_price_usd, $data->actorId, 'adjusted_unit_price');
            }

            $existing = $this->invoices->findItemByProduct($invoice, $product->id);

            if ($existing !== null) {
                $this->invoices->updateItem($existing, [
                    'quantity' => $existing->quantity + $data->quantity,
                ] + ($adjusted !== null ? ['adjusted_unit_price_usd' => $adjusted] : []));
            } else {
                // السعر حسب فئة سعر الزبون (أول/ثاني)
                $listPrice = $product->priceFor($invoice->price_tier);

                $this->invoices->createItem($invoice, [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'quantity' => $data->quantity,
                    'cost_price_usd' => (float) $product->cost_price_usd,
                    'real_unit_price_usd' => $listPrice,
                    'adjusted_unit_price_usd' => $adjusted ?? $listPrice,
                ]);
            }

            return $this->recalculate($invoice);
        });
    }

    public function updateItem(Invoice $invoice, InvoiceItem $item, UpdateInvoiceItemData $data): Invoice
    {
        return $this->db->transaction(function () use ($invoice, $item, $data) {
            $this->ensureEditable($invoice);
            $this->assertItemBelongs($invoice, $item);

            $changes = [];

            if ($data->quantity !== null && $data->quantity !== $item->quantity) {
                $delta = $data->quantity - $item->quantity;

                $this->applyStock(
                    $invoice, $item->product_id, -$delta,
                    $delta > 0 ? StockMovementType::Sale : StockMovementType::Return,
                    StockSource::Invoice, $data->actorId, "تعديل كمية في فاتورة {$invoice->invoice_number}"
                );

                $changes['quantity'] = $data->quantity;
            }

            if ($data->adjustedUnitPrice !== null) {
                $changes['adjusted_unit_price_usd'] = $this->converter->toUsd(
                    $data->adjustedUnitPrice, $data->currency, (float) $invoice->exchange_rate
                );

                $this->assertNotBelowCost(
                    $changes['adjusted_unit_price_usd'], (float) $item->cost_price_usd, $data->actorId, 'adjusted_unit_price'
                );
            }

            if ($changes !== []) {
                $this->invoices->updateItem($item, $changes);
            }

            return $this->recalculate($invoice);
        });
    }

    public function removeItem(Invoice $invoice, InvoiceItem $item, int $actorId): Invoice
    {
        return $this->db->transaction(function () use ($invoice, $item, $actorId) {
            $this->ensureEditable($invoice);
            $this->assertItemBelongs($invoice, $item);

            $this->applyStock(
                $invoice, $item->product_id, $item->quantity, StockMovementType::Return,
                StockSource::Invoice, $actorId, "حذف بند من فاتورة {$invoice->invoice_number}"
            );

            $this->invoices->deleteItem($item);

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
            throw ValidationException::withMessages([
                'customer_id' => 'لا يمكن تغيير زبون فاتورة نهائية.',
            ]);
        }

        // بالمسودة: تغيير الزبون أو فئة السعر بيعيد تسعير البنود حسب الدور الجديد
        if ($invoice->status === InvoiceStatus::Draft
            && (array_key_exists('price_tier', $changes) || array_key_exists('customer_id', $changes))) {
            $explicit = isset($changes['price_tier']) ? PriceTier::from($changes['price_tier']) : null;
            $customerId = array_key_exists('customer_id', $changes) ? $changes['customer_id'] : $invoice->customer_id;
            $changes['price_tier'] = $this->resolveTier($explicit, $customerId !== null ? (int) $customerId : null);
        } else {
            unset($changes['price_tier']);
        }

        return $this->db->transaction(function () use ($invoice, $changes) {
            $oldTier = $invoice->price_tier;
            $this->invoices->update($invoice, $changes);

            if ($invoice->price_tier !== $oldTier) {
                return $this->repriceItems($invoice);
            }

            return $this->invoices->loadDetails($invoice);
        });
    }

    /** إنهاء المسودة مع تحديد الدفع: كامل، جزئي، أو دين */
    public function finalize(Invoice $invoice, PaymentPlanData $plan, int $actorId): Invoice
    {
        return $this->db->transaction(function () use ($invoice, $plan, $actorId) {
            if ($invoice->status !== InvoiceStatus::Draft) {
                throw new BusinessException('يمكن إنهاء المسودات فقط.', ErrorCode::DRAFT_NOT_FOUND, 404);
            }

            if ($invoice->items()->doesntExist()) {
                throw ValidationException::withMessages(['items' => 'لا يمكن إنهاء فاتورة فارغة.']);
            }

            $total = (float) $invoice->adjusted_total_usd;
            $payment = $this->resolvePayment($invoice, $plan, $total, (float) $invoice->exchange_rate, $actorId);

            $this->invoices->update($invoice, [
                'status' => InvoiceStatus::Final,
                'finalized_at' => now(),
                'paid_usd' => 0,
                'payment_status' => PaymentStatus::resolve($total, 0.0),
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
        $this->ensureEditable($invoice);

        return $this->db->transaction(function () use ($invoice, $data, $actor) {
            $invoice->load('items');
            $rate = (float) $invoice->exchange_rate;

            foreach ($data->prices as $itemId => $price) {
                /** @var InvoiceItem|null $item */
                $item = $invoice->items->firstWhere('id', $itemId);

                if ($item === null) {
                    throw ValidationException::withMessages([
                        'items' => "البند رقم {$itemId} لا يتبع هذه الفاتورة.",
                    ]);
                }

                $priceUsd = $this->converter->toUsd($price, $data->currency, $rate);
                $field = 'items.'.array_search($itemId, array_keys($data->prices), true).'.adjusted_unit_price';
                $this->assertNotBelowCost($priceUsd, (float) $item->cost_price_usd, $actor, $field);

                $this->invoices->updateItem($item, [
                    'adjusted_unit_price_usd' => $priceUsd,
                ]);
            }

            return $this->recalculate($invoice);
        });
    }

    /** إلغاء مسودة أو فاتورة نهائية مع إرجاع المخزون (ممنوع إن كانت عليها دفعات) */
    public function cancel(Invoice $invoice, int $userId): Invoice
    {
        $this->ensureEditable($invoice);

        if ((float) $invoice->paid_usd > 0) {
            throw ValidationException::withMessages([
                'invoice' => 'على الفاتورة دفعات مسجّلة. أبطِل الدفعات أولاً (سوبر أدمن) ثم ألغِ الفاتورة.',
            ]);
        }

        return $this->db->transaction(function () use ($invoice, $userId) {
            $invoice->load('items');

            foreach ($invoice->items as $item) {
                $this->applyStock(
                    $invoice, $item->product_id, $item->quantity, StockMovementType::Return,
                    StockSource::Invoice, $userId, "إلغاء فاتورة {$invoice->invoice_number}"
                );
            }

            $this->invoices->update($invoice, ['status' => InvoiceStatus::Cancelled]);

            return $this->invoices->loadDetails($invoice);
        });
    }

    public function ensureEditable(Invoice $invoice): void
    {
        if ($invoice->status === InvoiceStatus::Cancelled) {
            throw ValidationException::withMessages(['invoice' => 'لا يمكن تعديل فاتورة ملغاة.']);
        }

        if ($invoice->status === InvoiceStatus::Replaced) {
            throw ValidationException::withMessages([
                'invoice' => 'هي الفاتورة انلغت وطلعت بدالها فاتورة جديدة، اشتغل على الفاتورة الجديدة.',
            ]);
        }

        if ((float) $invoice->returned_usd > 0) {
            throw ValidationException::withMessages(['invoice' => 'لا يمكن تعديل فاتورة عليها مرتجعات.']);
        }
    }

    private function resolvePayment(Invoice $invoice, PaymentPlanData $plan, float $total, float $rate, int $actorId): ?PaymentData
    {
        if ($plan->mode !== PaymentMode::Full && $invoice->customer_id === null) {
            throw new BusinessException(
                'اربط الفاتورة بزبون قبل البيع بالدين أو بدفعة جزئية.',
                ErrorCode::CUSTOMER_REQUIRED,
                422,
                ['customer_id' => ['اربط الفاتورة بزبون قبل البيع بالدين أو بدفعة جزئية.']],
            );
        }

        if ($plan->mode === PaymentMode::Debt) {
            return null;
        }

        if ($plan->mode === PaymentMode::Full) {
            if ($total <= PaymentStatus::TOLERANCE) {
                return null;
            }

            // بالليرة: المجموع المقرّب (مجموع أسعار الوحدات المقرّبة)
            $amount = $plan->currency === Currency::Syp ? (float) $invoice->adjusted_total_syp : round($total, 4);

            return new PaymentData($amount, $plan->currency, $plan->method, $plan->note, $actorId);
        }

        $paid = (float) ($plan->amount ?? 0);
        $paidUsd = $this->converter->toUsd($paid, $plan->currency, $plan->currency === Currency::Syp ? $invoice->sypRate() : $rate);

        if ($paidUsd >= $total - PaymentStatus::TOLERANCE) {
            throw ValidationException::withMessages([
                'paid_amount' => 'المبلغ يغطي كامل الفاتورة، استخدم payment_mode=full.',
            ]);
        }

        return new PaymentData($paid, $plan->currency, $plan->method, $plan->note, $actorId);
    }

    private function resolveProduct(AddInvoiceItemData $data): Product
    {
        if ($data->productId !== null) {
            return $this->products->find($data->productId);
        }

        if ($data->barcode !== null) {
            return $this->products->findByBarcode($data->barcode)
                ?? throw new BusinessException('لا يوجد منتج بهذا الباركود.', ErrorCode::PRODUCT_NOT_FOUND, 404);
        }

        throw ValidationException::withMessages(['product_id' => 'حدد product_id أو barcode.']);
    }

    private function applyStock(
        Invoice $invoice,
        int $productId,
        int $quantity,
        StockMovementType $type,
        StockSource $source,
        int $actorId,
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

        $real = round($invoice->items->sum(
            fn (InvoiceItem $i) => $i->quantity * (float) $i->real_unit_price_usd
        ), 4);
        $adjusted = round($invoice->items->sum(
            fn (InvoiceItem $i) => $i->quantity * (float) $i->adjusted_unit_price_usd
        ), 4);
        $rate = (float) $invoice->exchange_rate;
        $realSyp = round($invoice->items->sum(
            fn (InvoiceItem $i) => $i->quantity * SypRounding::unitPrice($i->real_unit_price_usd, $rate)
        ), 2);
        $adjustedSyp = round($invoice->items->sum(
            fn (InvoiceItem $i) => $i->quantity * SypRounding::unitPrice($i->adjusted_unit_price_usd, $rate)
        ), 2);
        $paid = (float) $invoice->paid_usd;

        if ($paid - $adjusted > PaymentStatus::TOLERANCE) {
            throw ValidationException::withMessages([
                'invoice' => 'لا يمكن تخفيض إجمالي الفاتورة تحت المبلغ المدفوع عليها. أبطِل دفعة أولاً (سوبر أدمن).',
            ]);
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
            'real_total_usd' => $real,
            'adjusted_total_usd' => $adjusted,
            'real_total_syp' => $realSyp,
            'adjusted_total_syp' => $adjustedSyp,
            'payment_status' => $status,
        ]);

        return $this->invoices->loadDetails($invoice);
    }

    /** فئة السعر: يلي انبعتت صراحة، وإلا فئة الزبون، وإلا السعر الأول */
    private function resolveTier(?PriceTier $explicit, ?int $customerId): PriceTier
    {
        if ($explicit !== null) {
            return $explicit;
        }

        if ($customerId !== null) {
            return $this->customers->find($customerId)?->price_tier ?? PriceTier::First;
        }

        return PriceTier::First;
    }

    /** إعادة تسعير بنود المسودة بعد تغيير فئة السعر (البند يلي سعره معدّل يدوياً بيضل متل ما هو) */
    private function repriceItems(Invoice $invoice): Invoice
    {
        $invoice->load('items.product');

        foreach ($invoice->items as $item) {
            if ($item->product === null) {
                continue;
            }

            $wasListPrice = abs((float) $item->adjusted_unit_price_usd - (float) $item->real_unit_price_usd) < 0.00005;
            $newPrice = $item->product->priceFor($invoice->price_tier);

            $this->invoices->updateItem($item, ['real_unit_price_usd' => $newPrice]
                + ($wasListPrice ? ['adjusted_unit_price_usd' => $newPrice] : []));
        }

        return $this->recalculate($invoice);
    }

    /**
     * سعر البيع أقل من سعر التكلفة: مسموح للسوبر أدمن بس.
     * الرسالة بدون أي رقم (ما منكشف التكلفة للوركر).
     */
    private function assertNotBelowCost(float $priceUsd, float $costUsd, User|int $actor, string $field): void
    {
        if ($priceUsd >= $costUsd - 0.00005) {
            return;
        }

        $user = $actor instanceof User ? $actor : User::query()->find($actor);

        if ($user?->role->canSellBelowCost()) {
            return;
        }

        $message = 'السعر أقل من سعر التكلفة، وما عندك صلاحية تبيع بأقل من التكلفة.';

        throw new BusinessException($message, ErrorCode::BELOW_COST, 422, [$field => [$message]]);
    }

    private function assertSellable(Product $product): void
    {
        if (! $product->is_active) {
            throw ValidationException::withMessages([
                'items' => "المنتج «{$product->name}» غير متاح للبيع.",
            ]);
        }
    }

    private function assertItemBelongs(Invoice $invoice, InvoiceItem $item): void
    {
        abort_unless((int) $item->invoice_id === (int) $invoice->id, 404, 'البند لا يتبع هذه الفاتورة.');
    }
}