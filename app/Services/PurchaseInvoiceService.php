<?php

namespace App\Services;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\PurchaseInvoiceRepositoryInterface;
use App\DTOs\CreatePurchaseInvoiceData;
use App\DTOs\PurchaseItemData;
use App\DTOs\StockChangeData;
use App\Enums\PurchaseInvoiceStatus;
use App\Enums\StockMovementType;
use App\Enums\StockSource;
use App\Exceptions\BusinessException;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Support\ErrorCode;
use App\Support\LinePrice;
use App\Support\MoneyRounding;
use App\Support\ProductPrices;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;

/**
 * فواتير الشراء: جبت بضاعة وبدك تدخّلها عالمستودع.
 * - كل بند بيزيد مخزون المنتج (حركة مخزون purchase مربوطة بفاتورة الشراء).
 * - كل سطر إلو سعر الشراء للقطعة (unit_cost) ومجموع السطر، والفاتورة إلها المجموع الكلي.
 * - إذا مفعّل update_cost_price: سعر التكلفة بالمنتج بيصير سعر الشراء.
 * - إذا انكتب first_price أو second_price بالبند: بيتحدّث سعر البيع بالمنتج.
 * - الإلغاء (سوبر أدمن): بينقّص المخزون يلي انضاف، وبيرجّع سعر التكلفة القديم إذا ما حدا غيّرو بعدها.
 */
class PurchaseInvoiceService
{
    public function __construct(
        private readonly PurchaseInvoiceRepositoryInterface $purchases,
        private readonly ProductRepositoryInterface $products,
        private readonly StockService $stock,
        private readonly CurrencyConverter $converter,
        private readonly ConnectionInterface $db,
        private readonly CategoryFilter $categories,
    ) {}

    public function list(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->purchases->paginate($this->categories->resolve($filters), $perPage);
    }

    public function show(PurchaseInvoice $purchase): PurchaseInvoice
    {
        return $this->purchases->loadDetails($purchase);
    }

    public function create(CreatePurchaseInvoiceData $data): PurchaseInvoice
    {
        return $this->db->transaction(function () use ($data) {
            $rate = $this->converter->rate();

            $purchase = $this->purchases->create([
                'supplier_name' => $data->supplierName,
                'supplier_invoice_number' => $data->supplierInvoiceNumber,
                'user_id' => $data->actorId,
                'exchange_rate' => $rate,
                'currency' => $data->currency,
                'status' => PurchaseInvoiceStatus::Final,
                'purchased_at' => $data->purchasedAt,
                'notes' => $data->notes,
            ]);

            $totalUsd = 0.0;
            $totalSyp = 0.0;
            $totalQty = 0;

            foreach (array_values($data->items) as $index => $item) {
                try {
                    $product = $this->resolveProduct($item);
                } catch (BusinessException $e) {
                    throw $e->withFieldPrefix("items.{$index}");
                }

                $unitCostUsd = $item->unitCost === null ? null : $this->converter->toUsd($item->unitCost, $data->currency, $rate);
                $unit = $unitCostUsd === null ? null : LinePrice::typed($item->unitCost, $data->currency, $rate);
                $lineUsd = MoneyRounding::times($unit?->usd, $item->quantity);

                $this->purchases->createItem($purchase, [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'quantity' => $item->quantity,
                    'unit_cost_usd' => $unitCostUsd,
                    'unit_cost_syp' => $unit?->syp ?? 0,
                    'line_total_usd' => $lineUsd,
                    'previous_cost_price_usd' => $product->cost_price_usd, // null = ما كان إلو تكلفة
                ]);

                $this->stock->apply(new StockChangeData(
                    productId: $product->id,
                    quantity: $item->quantity,
                    type: StockMovementType::Purchase,
                    source: StockSource::Purchase,
                    userId: $data->actorId,
                    note: "فاتورة شراء {$purchase->purchase_number}",
                    purchaseInvoiceId: $purchase->id,
                ));

                $this->updateProductPrices($product, $item, $unitCostUsd, $data, $rate);

                $totalUsd = MoneyRounding::plus($totalUsd, $lineUsd);
                $totalSyp = MoneyRounding::plus($totalSyp, MoneyRounding::times($unit?->syp, $item->quantity));
                $totalQty += $item->quantity;
            }

            $this->purchases->update($purchase, [
                'total_usd' => $totalUsd,
                'total_syp' => $totalSyp, // مجموع أسعار الوحدات المقرّبة (متل فواتير البيع)
                'items_count' => count($data->items),
                'total_quantity' => $totalQty,
            ]);

            return $this->purchases->loadDetails($purchase->refresh());
        });
    }

    /** إلغاء فاتورة شراء (سوبر أدمن): بيشيل الكميات يلي انضافت من المخزون */
    public function cancel(PurchaseInvoice $purchase, int $actorId, ?string $reason = null): PurchaseInvoice
    {
        return $this->db->transaction(function () use ($purchase, $actorId, $reason) {
            $purchase = $this->purchases->lockForUpdate($purchase->id);

            if ($purchase->status === PurchaseInvoiceStatus::Cancelled) {
                throw BusinessException::rule(
                    ErrorCode::PURCHASE_ALREADY_CANCELLED, 'purchase', 'فاتورة الشراء ملغاة من قبل.'
                );
            }

            $purchase->load('items');

            /** @var PurchaseInvoiceItem $item */
            foreach ($purchase->items->reverse() as $item) { // بالعكس: إذا المنتج مكرر بيرجع لأقدم سعر
                // إذا انباعت البضاعة وما ضل مخزون كافي => insufficient_stock وما بيتغيّر شي
                $this->stock->apply(new StockChangeData(
                    productId: $item->product_id,
                    quantity: -$item->quantity,
                    type: StockMovementType::Adjustment,
                    source: StockSource::Purchase,
                    userId: $actorId,
                    note: "إلغاء فاتورة شراء {$purchase->purchase_number}",
                    purchaseInvoiceId: $purchase->id,
                ));

                // رجّع سعر التكلفة القديم بس إذا لسا سعر التكلفة هو يلي حطّتو هالفاتورة
                $product = $this->products->find($item->product_id);
                if ($item->unit_cost_usd !== null
                    && abs((float) $product->cost_price_usd - (float) $item->unit_cost_usd) < 0.00005) {
                    $this->products->update($product, ['cost_price_usd' => (float) $item->previous_cost_price_usd > 0 ? $item->previous_cost_price_usd : null]);
                }
            }

            $this->purchases->update($purchase, [
                'status' => PurchaseInvoiceStatus::Cancelled,
                'cancelled_by' => $actorId,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            return $this->purchases->loadDetails($purchase);
        });
    }

    private function resolveProduct(PurchaseItemData $item): Product
    {
        if ($item->productId !== null) {
            return $this->products->find($item->productId);
        }

        if ($item->barcode !== null) {
            return $this->products->findByBarcode($item->barcode)
                ?? throw new BusinessException(
                    'لا يوجد منتج بهذا الباركود. ضيف المنتج أولاً.',
                    ErrorCode::PRODUCT_NOT_FOUND,
                    404,
                    ['barcode' => ['لا يوجد منتج بهذا الباركود. ضيف المنتج أولاً.']],
                );
        }

        throw ValidationException::withMessages(['product_id' => 'حدد product_id أو barcode.']);
    }

    private function updateProductPrices(Product $product, PurchaseItemData $item, ?float $unitCostUsd, CreatePurchaseInvoiceData $data, float $rate): void
    {
        $changes = [];

        if ($unitCostUsd > 0 && $data->updateCostPrice) { // بضاعة ببلاش ما بتغيّر التكلفة
            $changes['cost_price_usd'] = $unitCostUsd;
        }

        $product = $this->products->find($product->id);
        $prices = array_filter(['first' => $item->firstPrice, 'second' => $item->secondPrice], fn (?float $price) => $price !== null);

        if ($prices !== []) {
            // المنتج بيضل مسعّر بعملته مهما كانت عملة فاتورة الشراء
            $changes += ProductPrices::columns($product, $product->price_currency, $data->currency, $prices, $rate);
        }

        if ($changes !== []) {
            $this->products->update($product, $changes);
        }
    }
}
